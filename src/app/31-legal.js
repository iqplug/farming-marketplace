// v14.7 · The Terms and Privacy Policy text (shown on /terms, /privacy and in the sign-up window), and the
// "read to the end, then accept" window used when creating an account.
// LEGAL_VERSION must equal IqpBox\Support\Legal::VERSION (tests/php/TermsConsentTest.php checks). Change both whenever
// either text changes, so new sign-ups accept the new text.
const LEGAL_VERSION = "2026-12-18";

const PRIVACY_SECTIONS = [
            ["1. Information we collect","We collect information you provide when registering (name, email, phone), transacting (order details, payment references), or using the IQP assistant (your questions, photos you send and its answers, kept for 90 days; for visitors who are not signed in, a one-way coded form of the internet address, used only to limit daily questions). We also automatically collect browser type, IP address, and usage data for security and analytics."],
            ["2. How we use your information","Your data is used to: process orders and payments; provide AI-powered farm advisory; send transactional emails and WhatsApp notifications; improve our marketplace; comply with Nigerian export regulations (NAFDAC, SON) and international trade law (EU GDPR, US FSMA)."],
            ["3. Data sharing","We share your data only with: payment processors (Paystack, Flutterwave) for transaction processing; logistics partners (Momentum Logistics, DHL) for shipment tracking; government bodies when legally required. Only when you choose them: ForgeLayer for crypto payments, Meta (WhatsApp) for order updates you switch on, Dojah for an ID check you ask for (NIN, BVN, passport, driver's licence or voter's card), and the named partner for pay later, cash advance, storage or inspection requests you agree to. On the haulage board, your phone number is shown only to the hauler whose quote you accept (or to the customer who accepts yours). We never sell your personal data to third parties."],
            ["4. Payment details","Card and bank details are entered on the Paystack or Flutterwave page and never stored by IQP Farms. We keep the payment reference and amount for escrow and dispute resolution."],
            ["5. Data security","All data is encrypted in transit (TLS 1.3) and at rest (AES-256). Admin access is rate-limited and logged. Session tokens expire after 24 hours. We maintain regular security audits of our cPanel-hosted infrastructure."],
            ["6. Cookies","We use session cookies for authentication only. We do not use advertising cookies or third-party trackers. The Instagram embed on our Journey page uses Instagram's own cookie policy."],
            ["7. Your rights","You may request: access to your data, correction of errors, deletion of your account, or export of your order history. Contact us at admin@iqpbox.com. We respond within 48 hours."],
            ["8. Nigerian law compliance","We comply with the Nigeria Data Protection Regulation (NDPR) 2019, the Consumer Protection Council Act, and NAFDAC regulations for food export documentation."],
            ["9. Farm World, gifts, agents and farm pages","Farm World counts visits, stall opens and orders under a random code kept in your browser for 30 days; it does not store your IP address or device details. When you send a gift, the recipient's name, phone number and address are used to deliver it and to text them the handover code. Farmers registered by an IQP agent agree to it first, and an agent can list produce, see orders and set up a bank account only for the farmers they registered. Farm pages show the state and LGA, never the exact address. Export documents are seen only by the seller who uploaded them and IQP staff. Handover photos and grade photos are shown to the buyer and seller of that order and to staff; only the count of A, B and C grades appears on the farm page."],
            ["10. Text messages (SMS)","If you give us a mobile number, we text you only about your account and orders: codes to confirm your number or sign in, order and payment confirmations, payout notices, and delivery handover codes. We do not send marketing texts. How often depends on what you do on the site, usually a few texts per order. Message and data rates may apply. Reply STOP to any text to stop them and HELP for help, or email admin@iqpbox.com and we will stop. Your mobile number and your agreement to receive texts are never sold, rented or shared with third parties or affiliates for their marketing. We pass your number only to the text provider (such as Twilio, Termii or Africa's Talking) to deliver our own messages. Gift recipients' numbers are used once, to text the handover code."],
            ["11. Contact","IQP Farms Limited · Olofa Village Area, Badeku Ona-Ara LCDA, Ibadan, Oyo State, Nigeria · admin@iqpbox.com · +234 814 855 9017"],
];

const TERMS_SECTIONS = [
            ["1. Acceptance of terms","By using IQP Farms Marketplace (iqpbox.com), you agree to these Terms. If you do not agree, do not use the platform. These Terms apply to buyers, sellers (farmers, wholesalers), and visitors."],
            ["2. Marketplace rules","Sellers must list only verified, NAFDAC-compliant products. Buyers must provide accurate shipping details. All parties must communicate professionally. Fraudulent listings or transactions will result in immediate account suspension."],
            ["3. Payment & escrow","All payments are held in escrow until the buyer confirms delivery. Each seller's share of an order is held separately. If the buyer has not confirmed delivery 7 days after the order ships, the seller's share is released, unless IQP Farms has put that payment on hold because of a dispute. To report a problem with an order, contact us before then. Buyers pay the listed price and no platform fee. IQP Farms charges sellers a commission of 1% of each sale (or the rate shown in the seller's payouts page), taken from the seller's share when escrow releases it; nothing is charged on refunded money. The payment provider's fees may apply."],
            ["4. Export compliance","Sellers are responsible for obtaining NAFDAC registration, phytosanitary certificates, and EUDR compliance documentation. IQP Farms provides guidance via GlobalExport™ but is not liable for customs clearance outcomes."],
            ["5. IQP assistant disclaimer","The IQP assistant is powered by Claude (Anthropic) and provides general agricultural guidance. It can only suggest actions such as adding to your cart: nothing is bought, posted or listed until you press Confirm, and it never pays, releases escrow or moves money. It is not a substitute for professional agronomists, certified extension workers, or legal export advisors. Always verify AI recommendations with qualified professionals."],
            ["6. Dispute resolution","Disputes must be filed within 14 days of delivery (or expected delivery date). IQP Farms admin team reviews evidence from both parties within 5 business days. Our decision is final. Funds remain in escrow during dispute review."],
            ["7. Intellectual property","The IQP Farms name, logo and site content belong to IQP Farms Limited. Unauthorized use is prohibited."],
            ["8. Limitation of liability","IQP Farms Limited is not liable for: crop quality disputes beyond our escrow policy; shipping delays caused by third-party logistics; force majeure events (floods, government policy changes, pandemics)."],
            ["9. Governing law","These Terms are governed by Nigerian law. Disputes shall be resolved in Oyo State courts or via the Lagos Court of Arbitration, at IQP Farms' discretion."],
            ["10. Text messages (SMS)","By adding a mobile number you agree that IQP Farms may text you about your account and orders: sign-in and confirmation codes, order, payment and payout updates, and delivery handover codes. No marketing texts are sent. Message frequency varies with your activity. Message and data rates may apply. Reply STOP to opt out at any time and HELP for help, or contact admin@iqpbox.com. Carriers are not liable for delayed or undelivered messages. See the Privacy Policy for how your number is used."],
            ["11. Contact","IQP Farms Limited (RC 7644514) · Ibadan, Oyo State, Nigeria · legal@iqpbox.com"],
];

/** The full Terms and Privacy Policy in a window. "Accept" works once the reader has scrolled to the end. */
const LegalConsentDialog = ({ onAccept, onClose }) => {
    const bodyRef = React.useRef(null), boxRef = React.useRef(null);
    const [atEnd, setAtEnd] = React.useState(false);
    const check = React.useCallback(() => {
        const b = bodyRef.current;
        if (b && b.scrollTop + b.clientHeight >= b.scrollHeight - 12) setAtEnd(true);
    }, []);
    React.useEffect(() => {
        const prev = document.activeElement, overflow = document.body.style.overflow;
        document.body.style.overflow = "hidden";
        if (bodyRef.current) bodyRef.current.focus();          // arrow keys, Page Down and Space scroll the text
        check();                                               // short text on a tall screen: nothing to scroll
        return () => { document.body.style.overflow = overflow; if (prev && prev.focus) prev.focus(); };
    }, [check]);
    const onKey = (e) => {
        if (e.key === "Escape") { e.preventDefault(); onClose(); return; }
        if (e.key !== "Tab" || !boxRef.current) return;
        const f = [...boxRef.current.querySelectorAll("button, a[href], [tabindex='0']")].filter(x => !x.disabled && x.offsetParent);
        if (!f.length) return;
        if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    };
    const part = (title, rows) => React.createElement("section", { "aria-label": title },
        React.createElement("h3", { className: "legal-part" }, title),
        rows.map(([h, b]) => React.createElement("div", { key: h, className: "legal-sec" },
            React.createElement("h4", null, h), React.createElement("p", null, b))));
    return React.createElement("div", { className: "legal-backdrop", onMouseDown: (e) => { if (e.target === e.currentTarget) onClose(); } },
        React.createElement("div", { ref: boxRef, className: "legal-dialog", role: "dialog", "aria-modal": "true", "aria-labelledby": "legal-title", onKeyDown: onKey },
            React.createElement("div", { className: "legal-head" },
                React.createElement("h2", { id: "legal-title" }, "Terms & Conditions and Privacy Policy"),
                React.createElement("button", { type: "button", className: "legal-x", "aria-label": "Close without accepting", onClick: onClose }, "✕")),
            React.createElement("div", { ref: bodyRef, className: "legal-body", tabIndex: 0, onScroll: check, "aria-label": "Terms and Privacy Policy text. Scroll to the end to accept." },
                React.createElement("p", { className: "legal-ver" }, "IQP Farms Limited · Version of " + new Date(LEGAL_VERSION + "T12:00:00").toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" })),
                part("Terms & Conditions", TERMS_SECTIONS),
                part("Privacy Policy", PRIVACY_SECTIONS),
                React.createElement("p", { className: "legal-end" }, "End of the Terms and Privacy Policy.")),
            React.createElement("div", { className: "legal-foot" },
                React.createElement("span", { id: "legal-hint", className: "legal-hint", "aria-live": "polite" }, atEnd ? "Thank you for reading. You can accept now." : "Scroll to the end to continue."),
                React.createElement("button", { type: "button", className: "btn btn-p", disabled: !atEnd, "aria-describedby": "legal-hint", onClick: onAccept }, "Accept"))));
};

/** The sign-up tick box. Ticking it opens the window; it only becomes ticked through "Accept". */
const LegalConsent = ({ accepted, setAccepted, open, setOpen }) => React.createElement(React.Fragment, null,
    React.createElement("div", { className: "legal-check" + (accepted ? " on" : "") },
        React.createElement("input", { id: "legal-ok", type: "checkbox", checked: accepted,
            onChange: (e) => { if (e.target.checked) setOpen(true); else setAccepted(false); } }),
        React.createElement("label", { htmlFor: "legal-ok" }, accepted ? "I have read and accept the Terms & Conditions and the Privacy Policy" : "Click to read and accept our Terms & Conditions and Privacy Policy"),
        React.createElement("button", { type: "button", className: "legal-read", onClick: () => setOpen(true) }, accepted ? "Read again" : "Read")),
    open ? React.createElement(LegalConsentDialog, { onClose: () => setOpen(false), onAccept: () => { setAccepted(true); setOpen(false); } }) : null);
