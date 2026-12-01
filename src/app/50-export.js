// ── GLOBAL EXPORT PAGE ─────────────────────────────────────
const GlobalExportPage = () => {
  const [country, setCountry] = React.useState("eu");
  const reqs = {
    eu: {
      list: ["EUDR Compliance Certificate","Phytosanitary Certificate (NAFDAC)","EU Organic Certification (if applicable)","Certificate of Origin","Fumigation Certificate","Packing List + Commercial Invoice"],
      note: "EU Deforestation Regulation (EUDR) requires farm-level traceability from Dec 2024."
    },
    usa: {
      list: ["FSMA Prior Notice (FDA)","Phytosanitary Certificate","FDA Food Facility Registration","Certificate of Origin","Bill of Lading","Customs Bond"],
      note: "FDA FSMA: File prior notice 2-5 days before vessel arrival at US port."
    },
    gulf: {
      list: ["Halal Certification (processed food)","Certificate of Origin","Phytosanitary Certificate","SASO Certificate (Saudi Arabia)","Health Certificate","Commercial Invoice"],
      note: "Gulf states require Halal certification for most processed agricultural products."
    }
  };
  const freight = [
    {name:"Maersk Line",type:"Sea Freight",route:"Lagos → Rotterdam / Hamburg",rate:"$0.00/20ft",icon:"🚢",color:"#1e40af"},
    {name:"DHL Express",type:"Air Freight",route:"Lagos → Worldwide",rate:"$0.00/kg",icon:"✈️",color:"#f59e0b"},
    {name:"Momentum Logistics Services",type:"Air & Sea Freight",route:"Lagos – Europe – Worldwide",rate:"$0.00/kg",icon:"🌍",color:"#22c55e",url:"https://momentumlogservices.com"},
  ];
  const docs = [
    "Commercial Invoice Template","Certificate of Origin","Packing List Template","Letter of Credit Guide","Phytosanitary Application Form"
  ];
  const modules = [
    {id:"farmpass",icon:"🪪",name:"FarmPassport™",tag:"Identity",color:"#7c3aed",desc:"Blockchain-linked digital farm identity"},
    {id:"iqpscore",icon:"⭐",name:"IQPScore™",tag:"Finance",color:"#d97706",desc:"AI credit & trust scoring 300–850"},
    {id:"cropchain",icon:"🔗",name:"CropChain™",tag:"Traceability",color:"#0891b2",desc:"Farm-to-buyer traceability QR scan"},
    {id:"weather",icon:"🌦️",name:"FarmWeatherOS™",tag:"Advisory",color:"#0369a1",desc:"Hyperlocal AI weather → farm decisions"},
    {id:"insurance",icon:"🛡️",name:"FarmInsure™",tag:"Protection",color:"#0f766e",desc:"Parametric crop insurance, auto-pays"},
    {id:"lend",icon:"🏦",name:"AgriLend™",tag:"Finance",color:"#1d4ed8",desc:"Embedded farm loan marketplace"},
    {id:"farmstore",icon:"🛒",name:"FarmStore Pro™",tag:"Inputs",color:"#15803d",desc:"Verified inputs + group buying pools"},
    {id:"farmwork",icon:"👷",name:"FarmWork Pro™",tag:"Labour",color:"#7c2d12",desc:"Labour & mechanization exchange"},
    {id:"export",icon:"🌍",name:"GlobalExport™",tag:"Export",color:"#1e1b4b",desc:"Export intelligence hub EU/USA/Gulf"},
    {id:"community",icon:"💬",name:"AgriCommunity™",tag:"Community",color:"#166534",desc:"Multilingual farming knowledge network"},
  ].filter(m => m.id === "export" || ((window.__iqpSettings || {}).features || []).includes(m.id));  // unbuilt modules stay hidden
  return React.createElement("div", {className:"afade"},
    React.createElement(SH, {title:"🌍 GlobalExport™", sub:"Export intelligence hub — EU, USA, Gulf compliance toolkit"}),
    // Platform Modules
    React.createElement("div", {style:{marginBottom:36}},
      React.createElement("h3",{style:{fontSize:18,fontWeight:800,color:"#d1fae5",marginBottom:6}},"Platform Modules"),
      React.createElement("p",{style:{fontSize:13,color:"#6b7280",marginBottom:18}},"Every tool a farmer and buyer needs in one place"),
      React.createElement("div",{style:{display:"grid",gridTemplateColumns:"repeat(auto-fill,minmax(200px,1fr))",gap:14}},
        modules.map(m=>React.createElement("div",{key:m.id,style:{background:"#0f1f0f",border:"1px solid #166534",borderRadius:18,padding:20,cursor:"pointer",transition:"all .2s"},
          onMouseEnter:e=>{e.currentTarget.style.borderColor="#22c55e";e.currentTarget.style.transform="translateY(-2px)"},
          onMouseLeave:e=>{e.currentTarget.style.borderColor="#166534";e.currentTarget.style.transform="translateY(0)"}},
          React.createElement("div",{style:{fontSize:26,marginBottom:10}},m.icon),
          React.createElement("div",{style:{display:"flex",alignItems:"center",gap:7,marginBottom:6}},
            React.createElement("div",{style:{fontSize:13,fontWeight:700,color:"#d1fae5"}},m.name),
            React.createElement("span",{style:{fontSize:9,background:`${m.color}22`,color:m.color,border:`1px solid ${m.color}44`,padding:"2px 6px",borderRadius:999,fontWeight:700}},m.tag)
          ),
          React.createElement("div",{style:{fontSize:12,color:"#6b7280",lineHeight:1.6}},m.desc)
        ))
      )
    ),
    // Payment Methods Strip
    React.createElement("div",{className:"card",style:{padding:22,marginBottom:32}},
      React.createElement("div",{style:{textAlign:"center",marginBottom:14,fontSize:12,color:"#6b7280",textTransform:"uppercase",letterSpacing:1.5,fontWeight:700}},"Accepted Payment Methods"),
      React.createElement("div",{style:{display:"flex",flexWrap:"wrap",gap:10,justifyContent:"center"}},
        [{id:"paystack",name:"Paystack",icon:"💳",cur:["NGN"]},
         {id:"flutterwave",name:"Flutterwave",icon:"🦋",cur:["NGN","USD","GBP","+3"]},
         {id:"wallet",name:"IQPBox Wallet",icon:"👛",cur:["NGN"]},
        ].map(g=>React.createElement("div",{key:g.id,style:{display:"flex",alignItems:"center",gap:8,background:"#052e16",border:"1px solid #166534",borderRadius:10,padding:"8px 14px"}},
          React.createElement("span",{style:{fontSize:18}},g.icon),
          React.createElement("div",null,
            React.createElement("div",{style:{fontSize:12,fontWeight:700,color:"#d1fae5"}},g.name),
            React.createElement("div",{style:{fontSize:10,color:"#6b7280"}},g.cur.join(", "))
          )
        ))
      )
    ),
    // Main export content
    React.createElement("div",{style:{display:"grid",gridTemplateColumns:"1fr 1fr",gap:20},className:"gr2"},
      React.createElement("div",null,
        React.createElement("div",{className:"card",style:{padding:22,marginBottom:18}},
          React.createElement("h3",{style:{color:"#d1fae5",marginBottom:14,fontSize:14,fontWeight:700}},"🗺️ Destination Checker"),
          React.createElement("div",{style:{display:"flex",gap:8,marginBottom:18}},
            [{id:"eu",l:"🇪🇺 EU"},{id:"usa",l:"🇺🇸 USA"},{id:"gulf",l:"🌙 Gulf"}].map(c=>
              React.createElement("button",{key:c.id,onClick:()=>setCountry(c.id),style:{flex:1,padding:"10px 0",borderRadius:10,border:`2px solid ${country===c.id?"#22c55e":"#166534"}`,background:country===c.id?"rgba(34,197,94,.12)":"transparent",color:country===c.id?"#22c55e":"#d1fae5",fontWeight:700,fontSize:13,cursor:"pointer",fontFamily:"inherit"}},c.l)
            )
          ),
          reqs[country].list.map((r,i)=>React.createElement("div",{key:i,style:{display:"flex",gap:10,padding:"9px 0",borderBottom:"1px solid rgba(22,67,52,.35)"}},
            React.createElement("span",{style:{color:"#22c55e",fontWeight:700}},"✓"),
            React.createElement("span",{style:{fontSize:13,color:"#d1fae5"}},r)
          )),
          React.createElement("div",{style:{background:"rgba(59,130,246,.07)",borderRadius:10,padding:12,marginTop:14,fontSize:12,color:"#93c5fd",lineHeight:1.7}},"ℹ️ "+reqs[country].note)
        ),
        React.createElement("div",{className:"card",style:{padding:22}},
          React.createElement("h3",{style:{color:"#d1fae5",marginBottom:14,fontSize:14,fontWeight:700}},"📦 Incoterms Wizard"),
          [["FOB","Free on Board — seller delivers to port"],["CIF","Cost, Insurance, Freight — seller covers to destination"],["DAP","Delivered at Place — seller covers door to door"],["EXW","Ex Works — buyer collects from farm gate"]].map(([t,d])=>
            React.createElement("div",{key:t,style:{display:"flex",gap:12,padding:"9px 0",borderBottom:"1px solid rgba(22,67,52,.3)"}},
              React.createElement("div",{style:{background:"rgba(34,197,94,.1)",border:"1px solid #166534",borderRadius:6,padding:"4px 10px",fontWeight:800,fontSize:13,color:"#22c55e",flexShrink:0}},t),
              React.createElement("div",{style:{fontSize:12,color:"#6b7280"}},d)
            )
          )
        )
      ),
      React.createElement("div",null,
        React.createElement("div",{className:"card",style:{padding:22,marginBottom:18}},
          React.createElement("h3",{style:{color:"#d1fae5",marginBottom:14,fontSize:14,fontWeight:700}},"🚢 Verified Freight Partners"),
          freight.map(f=>React.createElement("div",{key:f.name,style:{background:"#052e16",borderRadius:10,padding:14,marginBottom:10,border:`1px solid ${f.url?"#22c55e44":"#166534"}`}},
            React.createElement("div",{style:{display:"flex",justifyContent:"space-between",marginBottom:6}},
              React.createElement("span",{style:{fontWeight:700,color:"#d1fae5"}},f.icon+" "+f.name),
              React.createElement("span",{style:{fontSize:10,background:`${f.color}22`,color:f.color,border:`1px solid ${f.color}44`,padding:"2px 8px",borderRadius:999,fontWeight:700}},f.type)
            ),
            React.createElement("div",{style:{fontSize:12,color:"#6b7280",marginBottom:6}},f.route),
            React.createElement("div",{style:{display:"flex",justifyContent:"space-between",alignItems:"center"}},
              React.createElement("div",{style:{fontSize:14,fontWeight:700,color:"#22c55e"}},f.rate),
              f.url?React.createElement("a",{href:f.url,target:"_blank",rel:"noopener noreferrer",style:{fontSize:11,color:"#22c55e",border:"1px solid #166534",borderRadius:6,padding:"3px 8px",textDecoration:"none"}},"Visit Site →"):null
            )
          ))
        ),
        React.createElement("div",{className:"card",style:{padding:22}},
          React.createElement("h3",{style:{color:"#d1fae5",marginBottom:14,fontSize:14,fontWeight:700}},"📄 Document Templates"),
          docs.map(d=>React.createElement("div",{key:d,style:{display:"flex",justifyContent:"space-between",alignItems:"center",padding:"10px 0",borderBottom:"1px solid rgba(22,67,52,.3)"}},
            React.createElement("span",{style:{fontSize:13,color:"#d1fae5"}},"📄 "+d),
            React.createElement("button",{style:{background:"linear-gradient(135deg,#16a34a,#15803d)",border:"none",borderRadius:8,color:"#fff",padding:"5px 12px",fontSize:11,fontWeight:700,cursor:"pointer",fontFamily:"inherit"}, onClick:()=>window.__iqpToast("📄 \""+d+"\" template — download coming soon","info")},"⬇ Download")
          ))
        )
      )
    )
  );
};


// ══════════════════════════════════════════════════════════════
// NEW PAGES: Order Tracking, Notifications, Privacy, Terms, Blog
// ══════════════════════════════════════════════════════════════

