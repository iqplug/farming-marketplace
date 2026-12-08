// ── GLOBAL EXPORT PAGE ─────────────────────────────────────
const GlobalExportPage = () => {
  const [country, setCountry] = React.useState("eu");
  const reqs = {
    eu: {
      list: ["EUDR plot location data for the buyer's due diligence statement (cocoa, palm oil and other covered goods)","Phytosanitary Certificate (NAQS)","EU Organic Certification (if applicable)","Certificate of Origin","Fumigation Certificate","Packing List + Commercial Invoice"],
      note: "The EU Deforestation Regulation (EUDR) needs plot-level location data for covered goods such as cocoa and palm oil. Check the current start date with your buyer."
    },
    usa: {
      list: ["FSMA Prior Notice (FDA)","Phytosanitary Certificate","FDA Food Facility Registration","Certificate of Origin","Bill of Lading","Customs Bond"],
      note: "Send FDA prior notice before the shipment arrives: for sea freight, at least 8 hours before arrival."
    },
    gulf: {
      list: ["Halal Certification (processed food)","Certificate of Origin","Phytosanitary Certificate","SASO Certificate (Saudi Arabia)","Health Certificate","Commercial Invoice"],
      note: "Gulf states require Halal certification for most processed agricultural products."
    },
    // ── Africa (v14): each with the official source it comes from ──
    ecowas: {
      list: ["Phytosanitary certificate from NAQS","ECOWAS certificate of origin (ETLS) if the buyer's customs asks for one","Commercial invoice and packing list","NEPC exporter registration"],
      note: "Agricultural and livestock products from ECOWAS countries trade duty-free under the ECOWAS Trade Liberalisation Scheme (ETLS). The ECOWAS origin protocol says a certificate of origin is not required for agricultural and livestock products, and ECOWAS launched an electronic certificate of origin in November 2024.",
      src: [["ECOWAS ETLS FAQ","https://etls.ecowas.int/faqs/"],["ECOWAS e-Certificate of Origin","https://www.ecowas.int/?p=108403"]]
    },
    afcfta: {
      list: ["AfCFTA certificate of origin from the Nigeria Customs Service","Supplier/producer's declaration and origin declaration form","Permits from NEPC, NAQS, NAFDAC or SON as the product needs","Customs bill of entry, bill of lading, commercial invoice, packing list","Certificate of analysis"],
      note: "To pay the lower AfCFTA tariff, goods must originate in an AfCFTA country and travel with an AfCFTA certificate of origin. Rules of origin differ by product, so check yours. Nigeria cut the processing time for AfCFTA certificates of origin to 24 hours in September 2026.",
      src: [["AfCFTA rules of origin manual","https://au-afcfta.org/wp-content/uploads/2024/02/RoO-Manual-English.pdf"],["Nigeria's 24-hour AfCFTA certificate (Sep 2026)","https://allafrica.com/stories/202609110080.html"]]
    },
    ghana: {
      list: ["Buyer registered with Ghana's PPRSD as an importer, with a PPRSD import permit","Phytosanitary certificate from NAQS","ECOWAS (ETLS) certificate of origin if asked","Commercial invoice and packing list"],
      note: "In Ghana, importers of agricultural products must register with the Plant Protection and Regulatory Services Directorate (PPRSD) and get an import permit. Some products also need Ghana FDA approval.",
      src: [["US trade.gov: Ghana import requirements","https://www.trade.gov/knowledge-product/ghana-import-requirements-and-documentation"]]
    },
    southafrica: {
      list: ["South African plant import permit held by the buyer (from NPPOZA, valid one year)","Original phytosanitary certificate from NAQS, sent with the goods","AfCFTA certificate of origin for the AfCFTA tariff","Commercial invoice, packing list, bill of lading"],
      note: "Most plant products need a South African import permit. Send a copy of the permit to NAQS before inspection; the original phytosanitary certificate must travel with the consignment, and inspectors check it at the port.",
      src: [["gov.za: plant import permit","https://www.gov.za/services/export-permits-import/phytosanitary-permit"]]
    },
    kenya: {
      list: ["KEPHIS import permit held by the buyer","Original phytosanitary certificate from NAQS","AfCFTA certificate of origin for the AfCFTA tariff","Commercial invoice and packing list"],
      note: "Kenya's Plant Protection Rules say no one may import a plant or plant product without a KEPHIS import permit and the original phytosanitary certificate from the exporting country.",
      src: [["Kenya Plant Protection (Importation) Rules","https://new.kenyalaw.org/akn/ke/act/ln/2009/108/eng@2022-12-31"]]
    }
  };
  const freight = [
    {name:"Maersk Line",type:"Sea Freight",route:"Lagos → Rotterdam / Hamburg",icon:"🚢",color:"#1e40af"},
    {name:"DHL Express",type:"Air Freight",route:"Lagos → Worldwide",icon:"✈️",color:"var(--plantain-ink)"},
    {name:"Momentum Logistics Services",type:"Air & Sea Freight",route:"From Lagos to Europe and beyond",icon:"🌍",color:"var(--green)",url:"https://momentumlogservices.com"},
  ];
  const docs = [
    "Commercial Invoice Template","Certificate of Origin","Packing List Template","Letter of Credit Guide","Phytosanitary Application Form"
  ];
  const modules = [
    {id:"farmpass",icon:"🪪",name:"FarmPassport™",tag:"Identity",color:"#5B2C91",desc:"Blockchain-linked digital farm identity"},
    {id:"iqpscore",icon:"⭐",name:"IQPScore™",tag:"Finance",color:"var(--plantain-ink)",desc:"AI credit & trust scoring 300–850"},
    {id:"cropchain",icon:"🔗",name:"CropChain™",tag:"Traceability",color:"#0891b2",desc:"Farm-to-buyer traceability QR scan"},
    {id:"weather",icon:"🌦️",name:"FarmWeatherOS™",tag:"Advisory",color:"#0369a1",desc:"Hyperlocal AI weather → farm decisions"},
    {id:"insurance",icon:"🛡️",name:"FarmInsure™",tag:"Protection",color:"#0f766e",desc:"Parametric crop insurance, auto-pays"},
    {id:"lend",icon:"🏦",name:"AgriLend™",tag:"Finance",color:"#1d4ed8",desc:"Embedded farm loan marketplace"},
    {id:"farmstore",icon:"🛒",name:"FarmStore Pro™",tag:"Inputs",color:"var(--green-dark)",desc:"Verified inputs + group buying pools"},
    {id:"farmwork",icon:"👷",name:"FarmWork Pro™",tag:"Labour",color:"#7c2d12",desc:"Labour & mechanization exchange"},
    {id:"export",icon:"🌍",name:"GlobalExport™",tag:"Export",color:"#1e1b4b",desc:"Export rules for Africa, EU, USA and the Gulf"},
    {id:"community",icon:"💬",name:"AgriCommunity™",tag:"Community",color:"var(--line)",desc:"Multilingual farming knowledge network"},
  ].filter(m => m.id === "export" || ((window.__iqpSettings || {}).features || []).includes(m.id));  // unbuilt modules stay hidden
  return React.createElement("div", {className:"afade"},
    React.createElement(SH, {title:"🌍 GlobalExport™", sub:"Export rules and documents for Africa, the EU, USA and the Gulf"}),
    // Platform Modules
    React.createElement("div", {style:{marginBottom:36}},
      React.createElement("h3",{style:{fontSize:18,fontWeight:800,color:"var(--ink)",marginBottom:6}},"Platform modules"),
      React.createElement("p",{style:{fontSize: 15,color:"var(--muted)",marginBottom:18}},"Every tool a farmer and buyer needs in one place"),
      React.createElement("div",{style:{display:"grid",gridTemplateColumns:"repeat(auto-fill,minmax(200px,1fr))",gap:14}},
        modules.map(m=>React.createElement("div",{key:m.id,style:{background:"var(--card)",border:"1px solid var(--line)",borderRadius:18,padding:20,cursor:"pointer",transition:"all .2s"},
          onMouseEnter:e=>{e.currentTarget.style.borderColor="var(--green)";e.currentTarget.style.transform="translateY(-2px)"},
          onMouseLeave:e=>{e.currentTarget.style.borderColor="var(--line)";e.currentTarget.style.transform="translateY(0)"}},
          React.createElement("div",{style:{fontSize:26,marginBottom:10}},m.icon),
          React.createElement("div",{style:{display:"flex",alignItems:"center",gap:7,marginBottom:6}},
            React.createElement("div",{style:{fontSize: 15,fontWeight:700,color:"var(--ink)"}},m.name),
            React.createElement("span",{style:{fontSize: 12,background:`${m.color}22`,color:m.color,border:`1px solid ${m.color}44`,padding:"2px 6px",borderRadius:999,fontWeight:700}},m.tag)
          ),
          React.createElement("div",{style:{fontSize: 14,color:"var(--muted)",lineHeight:1.6}},m.desc)
        ))
      )
    ),
    // Payment Methods Strip
    React.createElement("div",{className:"card",style:{padding:22,marginBottom:32}},
      React.createElement("h2",{style:{textAlign:"center",marginBottom:8,fontSize:18}},"How you pay"),
      React.createElement("p",{style:{textAlign:"center",color:"var(--muted)"}},"Pay online by card or bank transfer, or from your IQP wallet. Prices are in naira, and your payment is held in escrow until you confirm delivery.")
    ),
    // Main export content
    React.createElement("div",{style:{display:"grid",gridTemplateColumns:"1fr 1fr",gap:20},className:"gr2"},
      React.createElement("div",null,
        React.createElement("div",{className:"card",style:{padding:22,marginBottom:18}},
          React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"🗺️ Destination checker"),
          React.createElement("div",{style:{display:"flex",flexWrap:"wrap",gap:8,marginBottom:18}},
            [{id:"eu",l:"🇪🇺 EU"},{id:"usa",l:"🇺🇸 USA"},{id:"gulf",l:"🌙 Gulf"},{id:"ecowas",l:"🌍 ECOWAS"},{id:"afcfta",l:"🌍 AfCFTA (rest of Africa)"},{id:"ghana",l:"🇬🇭 Ghana"},{id:"southafrica",l:"🇿🇦 South Africa"},{id:"kenya",l:"🇰🇪 Kenya"}].map(c=>
              React.createElement("button",{key:c.id,onClick:()=>setCountry(c.id),"aria-pressed":country===c.id,style:{flex:"1 1 30%",padding:"10px 8px",borderRadius:10,border:`2px solid ${country===c.id?"var(--green)":"var(--line)"}`,background:country===c.id?"rgba(18,99,58,.12)":"transparent",color:country===c.id?"var(--green)":"var(--ink)",fontWeight:700,fontSize: 15,cursor:"pointer",fontFamily:"inherit"}},c.l)
            )
          ),
          reqs[country].list.map((r,i)=>React.createElement("div",{key:i,style:{display:"flex",gap:10,padding:"9px 0",borderBottom:"1px solid rgba(27,29,26,.12)"}},
            React.createElement("span",{style:{color:"var(--green)",fontWeight:700}},"✓"),
            React.createElement("span",{style:{fontSize: 15,color:"var(--ink)"}},r)
          )),
          React.createElement("div",{style:{background:"rgba(59,130,246,.07)",borderRadius:10,padding:12,marginTop:14,fontSize: 14,color:"var(--info)",lineHeight:1.7}},"ℹ️ "+reqs[country].note),
          reqs[country].src ? React.createElement("p",{style:{fontSize:13,margin:"8px 0 0",color:"var(--muted)"}},"Sources: ",reqs[country].src.map(([t,u],i)=>React.createElement(React.Fragment,{key:u},i?" · ":"",React.createElement("a",{href:u,target:"_blank",rel:"noopener noreferrer"},t)))) : null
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

