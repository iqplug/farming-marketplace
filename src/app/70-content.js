// ── PRIVACY POLICY PAGE ────────────────────────────────────
const PrivacyPage = () => React.createElement("div",{className:"afade",style:{maxWidth:760,margin:"0 auto"}},
    React.createElement(SH,{title:"🔒 Privacy Policy",sub:"IQP Farms Limited · Last updated: December 8, 2026"}),
    React.createElement("div",{className:"card",style:{padding:32}},
        ...[
            ["1. Information we collect","We collect information you provide when registering (name, email, phone), transacting (order details, payment references), or using the IQP assistant (your questions, photos you send and its answers, kept for 90 days; for visitors who are not signed in, a one-way coded form of the internet address, used only to limit daily questions). We also automatically collect browser type, IP address, and usage data for security and analytics."],
            ["2. How we use your information","Your data is used to: process orders and payments; provide AI-powered farm advisory; send transactional emails and WhatsApp notifications; improve our marketplace; comply with Nigerian export regulations (NAFDAC, SON) and international trade law (EU GDPR, US FSMA)."],
            ["3. Data sharing","We share your data only with: payment processors (Paystack, Flutterwave) for transaction processing; logistics partners (Momentum Logistics, DHL) for shipment tracking; government bodies when legally required. Only when you choose them: ForgeLayer for crypto payments, Meta (WhatsApp) for order updates you switch on, Dojah for a NIN check you ask for, and the named partner for pay later, cash advance, storage or inspection requests you agree to. On the haulage board, your phone number is shown only to the hauler whose quote you accept (or to the customer who accepts yours). We never sell your personal data to third parties."],
            ["4. Payment details","Card and bank details are entered on the Paystack or Flutterwave page and never stored by IQP Farms. We keep the payment reference and amount for escrow and dispute resolution."],
            ["5. Data security","All data is encrypted in transit (TLS 1.3) and at rest (AES-256). Admin access is rate-limited and logged. Session tokens expire after 24 hours. We maintain regular security audits of our cPanel-hosted infrastructure."],
            ["6. Cookies","We use session cookies for authentication only. We do not use advertising cookies or third-party trackers. The Instagram embed on our Journey page uses Instagram's own cookie policy."],
            ["7. Your rights","You may request: access to your data, correction of errors, deletion of your account, or export of your order history. Contact us at admin@iqpbox.com. We respond within 48 hours."],
            ["8. Nigerian law compliance","We comply with the Nigeria Data Protection Regulation (NDPR) 2019, the Consumer Protection Council Act, and NAFDAC regulations for food export documentation."],
            ["9. Farm World, gifts, agents and farm pages","Farm World counts visits, stall opens and orders under a random code kept in your browser for 30 days; it does not store your IP address or device details. When you send a gift, the recipient's name, phone number and address are used to deliver it and to text them the handover code. Farmers registered by an IQP agent agree to it first, and an agent can list produce, see orders and set up a bank account only for the farmers they registered. Farm pages show the state and LGA, never the exact address. Export documents are seen only by the seller who uploaded them and IQP staff. Handover photos and grade photos are shown to the buyer and seller of that order and to staff; only the count of A, B and C grades appears on the farm page."],
            ["10. Text messages (SMS)","If you give us a mobile number, we text you only about your account and orders: codes to confirm your number or sign in, order and payment confirmations, payout notices, and delivery handover codes. We do not send marketing texts. How often depends on what you do on the site, usually a few texts per order. Message and data rates may apply. Reply STOP to any text to stop them and HELP for help, or email admin@iqpbox.com and we will stop. Your mobile number and your agreement to receive texts are never sold, rented or shared with third parties or affiliates for their marketing. We pass your number only to the text provider (such as Twilio, Termii or Africa's Talking) to deliver our own messages. Gift recipients' numbers are used once, to text the handover code."],
            ["11. Contact","IQP Farms Limited · Olofa Village Area, Badeku Ona-Ara LCDA, Ibadan, Oyo State, Nigeria · admin@iqpbox.com · +234 814 855 9017"],
        ].map(([h,b])=>React.createElement("div",{key:h,style:{marginBottom:24}},
            React.createElement("h2",{style:{color:"var(--green)",marginBottom:8,fontSize:15,fontWeight:700}},h),
            React.createElement("p",{style:{color:"var(--green-dark)",lineHeight:1.8,fontSize: 15}},b)
        ))
    )
);

// ── TERMS & CONDITIONS PAGE ────────────────────────────────
const TermsPage = () => React.createElement("div",{className:"afade",style:{maxWidth:760,margin:"0 auto"}},
    React.createElement(SH,{title:"📄 Terms & Conditions",sub:"IQP Farms Limited · Effective: January 1, 2026 · Updated: December 8, 2026"}),
    React.createElement("div",{className:"card",style:{padding:32}},
        ...[
            ["1. Acceptance of terms","By using IQP Farms Marketplace (iqpbox.com), you agree to these Terms. If you do not agree, do not use the platform. These Terms apply to buyers, sellers (farmers, wholesalers), and visitors."],
            ["2. Marketplace rules","Sellers must list only verified, NAFDAC-compliant products. Buyers must provide accurate shipping details. All parties must communicate professionally. Fraudulent listings or transactions will result in immediate account suspension."],
            ["3. Payment & escrow","All payments are held in escrow until the buyer confirms delivery. Each seller's share of an order is held separately. If the buyer has not confirmed delivery 7 days after the order ships, the seller's share is released, unless IQP Farms has put that payment on hold because of a dispute. To report a problem with an order, contact us before then. IQP Farms currently charges no platform fee; the payment provider's fees may apply."],
            ["4. Export compliance","Sellers are responsible for obtaining NAFDAC registration, phytosanitary certificates, and EUDR compliance documentation. IQP Farms provides guidance via GlobalExport™ but is not liable for customs clearance outcomes."],
            ["5. IQP assistant disclaimer","The IQP assistant is powered by Claude (Anthropic) and provides general agricultural guidance. It can only suggest actions such as adding to your cart: nothing is bought, posted or listed until you press Confirm, and it never pays, releases escrow or moves money. It is not a substitute for professional agronomists, certified extension workers, or legal export advisors. Always verify AI recommendations with qualified professionals."],
            ["6. Dispute resolution","Disputes must be filed within 14 days of delivery (or expected delivery date). IQP Farms admin team reviews evidence from both parties within 5 business days. Our decision is final. Funds remain in escrow during dispute review."],
            ["7. Intellectual property","The IQP Farms name, logo and site content belong to IQP Farms Limited. Unauthorized use is prohibited."],
            ["8. Limitation of liability","IQP Farms Limited is not liable for: crop quality disputes beyond our escrow policy; shipping delays caused by third-party logistics; force majeure events (floods, government policy changes, pandemics)."],
            ["9. Governing law","These Terms are governed by Nigerian law. Disputes shall be resolved in Oyo State courts or via the Lagos Court of Arbitration, at IQP Farms' discretion."],
            ["10. Text messages (SMS)","By adding a mobile number you agree that IQP Farms may text you about your account and orders: sign-in and confirmation codes, order, payment and payout updates, and delivery handover codes. No marketing texts are sent. Message frequency varies with your activity. Message and data rates may apply. Reply STOP to opt out at any time and HELP for help, or contact admin@iqpbox.com. Carriers are not liable for delayed or undelivered messages. See the Privacy Policy for how your number is used."],
            ["11. Contact","IQP Farms Limited (RC 7644514) · Ibadan, Oyo State, Nigeria · legal@iqpbox.com"],
        ].map(([h,b])=>React.createElement("div",{key:h,style:{marginBottom:24}},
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
