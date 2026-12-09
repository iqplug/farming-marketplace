// ── GLOBAL EXPORT PAGE ─────────────────────────────────────
const GlobalExportPage = ({ setNav }) => {
  const [country, setCountry] = React.useState("ecowas");
  // v14: rules come from Admin → Export rules (each with sources and the date IQP staff last checked them)
  const [rules, setRules] = React.useState(null);
  React.useEffect(() => { getJsonEndpoint("api/export.php", { action: "rules" }).then(({ data }) => { const rs = (data && data.rules) || []; setRules(rs); if (rs.length && !rs.find((r) => r.code === country)) setCountry(rs[0].code); }).catch(() => setRules([])); }, []);
  const rule = (rules || []).find((r) => r.code === country);
  const freight = [
    {name:"Maersk Line",type:"Sea Freight",route:"Lagos → Rotterdam / Hamburg",icon:"🚢",color:"#1e40af"},
    {name:"DHL Express",type:"Air Freight",route:"Lagos → Worldwide",icon:"✈️",color:"var(--plantain-ink)"},
    {name:"Momentum Logistics Services",type:"Air & Sea Freight",route:"From Lagos to Europe and beyond",icon:"🌍",color:"var(--green)",url:"https://momentumlogservices.com"},
  ];
  const docs = [
    "Commercial Invoice Template","Certificate of Origin","Packing List Template","Letter of Credit Guide","Phytosanitary Application Form"
  ];
  return React.createElement("div", {className:"afade"},
    React.createElement(SH, {title:"🌍 GlobalExport™", sub:"Export rules and documents for Africa, the EU, USA and the Gulf"}),
    // Tools (v14: real features only)
    React.createElement("div", {style:{marginBottom:36}},
      React.createElement("h3",{style:{fontSize:18,fontWeight:800,color:"var(--ink)",marginBottom:6}},"Tools for farmers and buyers"),
      React.createElement(ToolTiles, { setNav })
    ),
    // Payment Methods Strip
    React.createElement("div",{className:"card",style:{padding:22,marginBottom:32}},
      React.createElement("h2",{style:{textAlign:"center",marginBottom:8,fontSize:18}},"How you pay"),
      React.createElement("p",{style:{textAlign:"center",color:"var(--muted)"}},"Pay online by card or bank transfer. Prices are in naira, and your payment is held in escrow until you confirm delivery.")
    ),
    // Main export content
    React.createElement("div",{style:{display:"grid",gridTemplateColumns:"1fr 1fr",gap:20},className:"gr2"},
      React.createElement("div",null,
        React.createElement("div",{className:"card",style:{padding:22,marginBottom:18}},
          React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"🗺️ Destination checker"),
          rules === null ? React.createElement("p", null, "Loading…") : React.createElement(React.Fragment, null,
            ["africa", "world"].map((rg) => React.createElement("div", { key: rg, style: { marginBottom: 12 } },
              React.createElement("div", { style: { fontSize: 13, fontWeight: 700, color: "var(--muted)", marginBottom: 6 } }, rg === "africa" ? "Africa" : "Rest of the world"),
              React.createElement("div", { style: { display: "flex", flexWrap: "wrap", gap: 8 } }, rules.filter((r) => r.region === rg).map((c) =>
                React.createElement("button", { key: c.code, onClick: () => setCountry(c.code), "aria-pressed": country === c.code, style: { flex: "1 1 30%", padding: "10px 8px", borderRadius: 10, border: `2px solid ${country === c.code ? "var(--green)" : "var(--line)"}`, background: country === c.code ? "rgba(18,99,58,.12)" : "transparent", color: country === c.code ? "var(--green)" : "var(--ink)", fontWeight: 700, fontSize: 14, cursor: "pointer" } }, c.flag + " " + c.name))))),
            rule ? React.createElement(React.Fragment, null,
              rule.documents.map((r, i) => React.createElement("div", { key: i, style: { display: "flex", gap: 10, padding: "9px 0", borderBottom: "1px solid rgba(27,29,26,.12)" } },
                React.createElement("span", { style: { color: "var(--green)", fontWeight: 700 } }, "✓"), React.createElement("span", { style: { fontSize: 15, color: "var(--ink)" } }, r))),
              rule.note ? React.createElement("div", { style: { background: "rgba(59,130,246,.07)", borderRadius: 10, padding: 12, marginTop: 14, fontSize: 14, color: "var(--info)", lineHeight: 1.7 } }, "ℹ️ " + rule.note) : null,
              rule.sources.length ? React.createElement("p", { style: { fontSize: 13, margin: "8px 0 0", color: "var(--muted)" } }, "Sources: ", rule.sources.map(([t, u], i) => React.createElement(React.Fragment, { key: u }, i ? " · " : "", React.createElement("a", { href: u, target: "_blank", rel: "noopener noreferrer" }, t)))) : null,
              React.createElement("p", { style: { fontSize: 13, margin: "6px 0 0", color: "var(--muted)" } }, rule.checked_at ? "Checked by IQP staff on " + rule.checked_at + "." : "Not yet checked by IQP staff. Rules change; confirm with your buyer and the authority before you ship.")) : null)
        ),
        React.createElement("div",{className:"card",style:{padding:22}},
          React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"📦 Incoterms wizard"),
          [["FOB","Free on Board: the seller delivers to the port"],["CIF","Cost, Insurance, Freight: the seller pays up to the destination port"],["DAP","Delivered at Place: the seller delivers to the buyer's address"],["EXW","Ex Works: the buyer collects at the farm gate"]].map(([t,d])=>
            React.createElement("div",{key:t,style:{display:"flex",gap:12,padding:"9px 0",borderBottom:"1px solid rgba(27,29,26,.12)"}},
              React.createElement("div",{style:{background:"rgba(18,99,58,.1)",border:"1px solid var(--line)",borderRadius:6,padding:"4px 10px",fontWeight:800,fontSize: 15,color:"var(--green)",flexShrink:0}},t),
              React.createElement("div",{style:{fontSize: 14,color:"var(--muted)"}},d)
            )
          )
        )
      ),
      React.createElement("div",null,
        React.createElement("div",{className:"card",style:{padding:22,marginBottom:18}},
          React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"Freight companies"),
          freight.map(f=>React.createElement("div",{key:f.name,style:{background:"var(--field)",borderRadius:10,padding:14,marginBottom:10,border:`1px solid ${f.url?"#22c55e44":"var(--line)"}`}},
            React.createElement("div",{style:{display:"flex",justifyContent:"space-between",marginBottom:6}},
              React.createElement("span",{style:{fontWeight:700,color:"var(--ink)"}},f.icon+" "+f.name),
              React.createElement("span",{style:{fontSize: 13,background:`${f.color}22`,color:f.color,border:`1px solid ${f.color}44`,padding:"2px 8px",borderRadius:999,fontWeight:700}},f.type)
            ),
            React.createElement("div",{style:{fontSize: 14,color:"var(--muted)",marginBottom:6}},f.route),
            React.createElement("div",{style:{display:"flex",justifyContent:"space-between",alignItems:"center"}},
              React.createElement("div",{style:{fontSize:14,color:"var(--muted)"}},"Ask them for a quote directly."),
              f.url?React.createElement("a",{href:f.url,target:"_blank",rel:"noopener noreferrer",style:{fontSize: 14,color:"var(--green)",border:"1px solid var(--line)",borderRadius:6,padding:"3px 8px",textDecoration:"none"}},"Visit Site →"):null
            )
          ))
        ),
        React.createElement("div",{className:"card",style:{padding:22}},
          React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"📄 Document templates"),
          docs.map(d=>React.createElement("div",{key:d,style:{display:"flex",justifyContent:"space-between",alignItems:"center",padding:"10px 0",borderBottom:"1px solid rgba(27,29,26,.12)"}},
            React.createElement("span",{style:{fontSize: 15,color:"var(--ink)"}},"📄 "+d),
            null
          ))
        )
      )
    )
  );
};


// ══════════════════════════════════════════════════════════════
// NEW PAGES: Order Tracking, Notifications, Privacy, Terms, Blog
// ══════════════════════════════════════════════════════════════

