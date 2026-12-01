// ── PRIVACY POLICY PAGE ────────────────────────────────────
const PrivacyPage = () => React.createElement("div",{className:"afade",style:{maxWidth:760,margin:"0 auto"}},
    React.createElement(SH,{title:"🔒 Privacy Policy",sub:"IQP Farms Limited · Last updated: January 1, 2026"}),
    React.createElement("div",{className:"card",style:{padding:32}},
        ...[
            ["1. Information We Collect","We collect information you provide when registering (name, email, phone), transacting (order details, payment references), or using our AI advisor (chat history for session quality). We also automatically collect browser type, IP address, and usage data for security and analytics."],
            ["2. How We Use Your Information","Your data is used to: process orders and payments; provide AI-powered farm advisory; send transactional emails and WhatsApp notifications; improve our marketplace; comply with Nigerian export regulations (NAFDAC, SON) and international trade law (EU GDPR, US FSMA)."],
            ["3. Data Sharing","We share your data only with: payment processors (Paystack, Flutterwave) for transaction processing; logistics partners (Momentum Logistics, DHL) for shipment tracking; government bodies when legally required. We never sell your personal data to third parties."],
            ["4. Payment details","Card and bank details are entered on the Paystack or Flutterwave page and never stored by IQP Farms. We keep the payment reference and amount for escrow and dispute resolution."],
            ["5. Data Security","All data is encrypted in transit (TLS 1.3) and at rest (AES-256). Admin access is rate-limited and logged. Session tokens expire after 24 hours. We maintain regular security audits of our cPanel-hosted infrastructure."],
            ["6. Cookies","We use session cookies for authentication only. We do not use advertising cookies or third-party trackers. The Instagram embed on our Journey page uses Instagram's own cookie policy."],
            ["7. Your Rights","You may request: access to your data, correction of errors, deletion of your account, or export of your order history. Contact us at admin@iqpbox.com. We respond within 48 hours."],
            ["8. Nigerian Law Compliance","We comply with the Nigeria Data Protection Regulation (NDPR) 2019, the Consumer Protection Council Act, and NAFDAC regulations for food export documentation."],
            ["9. Contact","IQP Farms Limited · Olofa Village Area, Badeku Ona-Ara LCDA, Ibadan, Oyo State, Nigeria · admin@iqpbox.com · +234 814 855 9017"],
        ].map(([h,b])=>React.createElement("div",{key:h,style:{marginBottom:24}},
            React.createElement("h3",{style:{color:"var(--green)",marginBottom:8,fontSize:15,fontWeight:700}},h),
            React.createElement("p",{style:{color:"var(--green-dark)",lineHeight:1.8,fontSize: 15}},b)
        ))
    )
);

// ── TERMS & CONDITIONS PAGE ────────────────────────────────
const TermsPage = () => React.createElement("div",{className:"afade",style:{maxWidth:760,margin:"0 auto"}},
    React.createElement(SH,{title:"📄 Terms & Conditions",sub:"IQP Farms Limited · Effective: January 1, 2026"}),
    React.createElement("div",{className:"card",style:{padding:32}},
        ...[
            ["1. Acceptance of Terms","By using IQPBox marketplace (iqpbox.com), you agree to these Terms. If you do not agree, do not use the platform. These Terms apply to buyers, sellers (farmers, wholesalers), and visitors."],
            ["2. Marketplace Rules","Sellers must list only verified, NAFDAC-compliant products. Buyers must provide accurate shipping details. All parties must communicate professionally. Fraudulent listings or transactions will result in immediate account suspension."],
            ["3. Payment & Escrow","All payments are held in escrow until the buyer confirms delivery. Each seller's share of an order is held separately. If the buyer has not confirmed delivery 7 days after the order ships, the seller's share is released, unless IQP Farms has put that payment on hold because of a dispute. To report a problem with an order, contact us before then. IQP Farms currently charges no platform fee; the payment provider's fees may apply."],
            ["4. Export Compliance","Sellers are responsible for obtaining NAFDAC registration, phytosanitary certificates, and EUDR compliance documentation. IQP Farms provides guidance via GlobalExport™ but is not liable for customs clearance outcomes."],
            ["5. AI Advisor Disclaimer","The IQPBox AI Farm Advisor is powered by Claude (Anthropic) and provides general agricultural guidance. It is not a substitute for professional agronomists, certified extension workers, or legal export advisors. Always verify AI recommendations with qualified professionals."],
            ["6. Dispute Resolution","Disputes must be filed within 14 days of delivery (or expected delivery date). IQP Farms admin team reviews evidence from both parties within 5 business days. Our decision is final. Funds remain in escrow during dispute review."],
            ["7. Intellectual Property","The IQP Farms name, logo and site content belong to IQP Farms Limited. Unauthorized use is prohibited."],
            ["8. Limitation of Liability","IQP Farms Limited is not liable for: crop quality disputes beyond our escrow policy; shipping delays caused by third-party logistics; force majeure events (floods, government policy changes, pandemics)."],
            ["9. Governing Law","These Terms are governed by Nigerian law. Disputes shall be resolved in Oyo State courts or via the Lagos Court of Arbitration, at IQP Farms' discretion."],
            ["10. Contact","IQP Farms Limited · RC No. 1234567 · Ibadan, Oyo State, Nigeria · legal@iqpbox.com"],
        ].map(([h,b])=>React.createElement("div",{key:h,style:{marginBottom:24}},
            React.createElement("h3",{style:{color:"var(--green)",marginBottom:8,fontSize:15,fontWeight:700}},h),
            React.createElement("p",{style:{color:"var(--green-dark)",lineHeight:1.8,fontSize: 15}},b)
        ))
    )
);

// ── BLOG PAGE ──────────────────────────────────────────────
const BLOG_POSTS = [
    {id:1,title:"How to Prepare Export-Ready Cassava for EU Markets in 2026",cat:"Export",date:"Jun 15, 2026",read:"5 min",emoji:"🍠",excerpt:"With EUDR regulations now in full effect, Nigerian cassava exporters must meet strict traceability requirements. Here's your complete checklist for EU-ready cassava exports from Nigeria."},
    {id:2,title:"IQPScore™ Explained: How Your Farm Trust Score is Calculated",cat:"Finance",date:"Jun 10, 2026",read:"4 min",emoji:"⭐",excerpt:"Your IQPScore™ determines your loan eligibility, insurance rates, and buyer trust. Learn exactly how the 300–850 score is computed and how to improve it."},
    {id:3,title:"Moringa Export Boom: Nigeria Positioned to Capture 40% Global Market",cat:"Market",date:"Jun 5, 2026",read:"6 min",emoji:"🌱",excerpt:"Global demand for moringa powder grew 28% in 2025. Nigerian farms—particularly from Oyo and Osun states—are perfectly positioned to dominate. Here's how."},
    {id:5,title:"Parametric Crop Insurance: How FarmInsure™ Auto-Pays on Weather Triggers",cat:"Insurance",date:"May 20, 2026",read:"3 min",emoji:"🛡️",excerpt:"Traditional crop insurance requires assessors and claim forms. FarmInsure™ pays automatically when weather data confirms a drought or flood trigger—no paperwork needed."},
    {id:6,title:"Cassava Stem Rot Prevention: A Practical Guide for Oyo State Farmers",cat:"Advisory",date:"May 12, 2026",read:"5 min",emoji:"🔬",excerpt:"Stem rot is the #1 cause of cassava yield loss in southwest Nigeria. Our AI Farm Advisor and field agronomists share the most effective prevention and treatment protocols."},
];

const BlogPage = ({ setNav }) => {
    const [cat, setCat] = React.useState("all");
    const cats = ["all","Export","Finance","Market","Payments","Insurance","Advisory"];
    const filtered = cat==="all"?BLOG_POSTS:BLOG_POSTS.filter(p=>p.cat===cat);
    return React.createElement("div",{className:"afade"},
        React.createElement(SH,{title:"📰 Blog & Farm Insights",sub:"IQP Farms Limited · Expert guides for Nigerian agricultural exporters"}),
        React.createElement("div",{style:{display:"flex",gap:8,flexWrap:"wrap",marginBottom:22}},
            cats.map(c=>React.createElement("button",{key:c,onClick:()=>setCat(c),style:{padding:"6px 14px",borderRadius:999,fontSize: 14,fontWeight:600,border:`1px solid ${c===cat?"var(--green)":"var(--line)"}`,background:c===cat?"rgba(18,99,58,.12)":"transparent",color:c===cat?"var(--green)":"var(--green-dark)",cursor:"pointer",fontFamily:"inherit"}},c))
        ),
        React.createElement("div",{style:{display:"grid",gridTemplateColumns:"repeat(auto-fill,minmax(300px,1fr))",gap:20}},
            filtered.map(p=>React.createElement("div",{key:p.id,className:"card card-h",style:{padding:0,cursor:"pointer"}},
                React.createElement("div",{style:{height:120,background:"linear-gradient(135deg,var(--field),var(--card))",display:"flex",alignItems:"center",justifyContent:"center",fontSize:56,position:"relative"}},
                    p.emoji,
                    React.createElement("span",{style:{position:"absolute",top:10,left:12,background:"rgba(18,99,58,.12)",border:"1px solid var(--line)",color:"var(--green)",padding:"3px 10px",borderRadius:999,fontSize: 13,fontWeight:700}},p.cat)
                ),
                React.createElement("div",{style:{padding:18}},
                    React.createElement("div",{style:{display:"flex",gap:10,marginBottom:8,fontSize: 14,color:"var(--muted)"}},
                        React.createElement("span",null,p.date),
                        React.createElement("span",null,"·"),
                        React.createElement("span",null,"📖 "+p.read+" read")
                    ),
                    React.createElement("h3",{style:{fontSize:14,fontWeight:700,color:"var(--ink)",marginBottom:8,lineHeight:1.5}},p.title),
                    React.createElement("p",{style:{fontSize: 14,color:"var(--muted)",lineHeight:1.7,marginBottom:14}},p.excerpt),
                    React.createElement("button",{className:"btn btn-o btn-sm",onClick:()=>setNav("ai")},"Ask AI about this →")
                )
            ))
        ),
        React.createElement("div",{className:"card",style:{padding:24,marginTop:28,background:"rgba(18,99,58,.04)"}},
            React.createElement("div",{style:{display:"flex",justifyContent:"space-between",alignItems:"center",flexWrap:"wrap",gap:16}},
                React.createElement("div",null,
                    React.createElement("h3",{style:{color:"var(--ink)",marginBottom:6}},"📧 Get Weekly Farm Intelligence"),
                    React.createElement("p",{style:{color:"var(--muted)",fontSize: 15}},"Market prices, export tips, weather alerts — every Monday morning.")
                ),
                React.createElement("div",{style:{display:"flex",gap:10}},
                    React.createElement("input",{id:"iqp-news-email",className:"fi",placeholder:"your@email.com",style:{width:220}}),
                    React.createElement("button", { className:"btn btn-p", onClick: async () => {
  var el=document.getElementById("iqp-news-email"); var em=el?el.value.trim():"";
  if(!em || em.indexOf("@")<0){ window.__iqpToast("Enter a valid email","warn"); return; }
  try{ await postJsonEndpoint("api/auth.php",{action:"contact",name:"Newsletter",email:em,subject:"Newsletter Signup",message:"Subscribe request from blog page"}); window.__iqpToast("📧 Subscribed! Farm intel every Monday.","info"); if(el) el.value=""; }
  catch(_){ window.__iqpToast("Could not subscribe, try again","warn"); }
} }, "Subscribe")
                )
            )
        )
    );
};

