// ── v15.2 Features page (/features): everything the IQP system does today, in plain words ──────────────────
// Only features that exist in this code. Ones that depend on a partner or a setting staff switch on are marked "when
// switched on". Update this list whenever a feature ships or is retired.
const FEATURE_GROUPS = [
    { icon: "🛒", title: "Buying", items: [
        ["Shop farm produce", "Browse produce by category, see the seller, the price per unit and the stock, and add to your cart. Your cart is kept even before you sign in.", "shop"],
        ["Escrow on every order", "You pay online and each seller's share is held until you confirm delivery or the release date passes. Report a problem before then and staff look at it.", "faq"],
        ["6-digit handover code", "Your order page shows a code. Give it to the seller or rider only when you have the goods; that records the handover."],
        ["Bulk buying (RFQ)", "Post what you need, how much and your budget; sellers send quotes with samples and lead times.", "marketplace"],
        ["Group buys and shared carts", "Join other buyers to reach a bulk price, or fill one cart with a friend."],
        ["Auctions", "Bid on lots that sellers put up for auction on the product page."],
        ["Gifts", "Send produce to someone else's address; the seller delivers it to them."],
        ["Price alerts", "Ask to be told when a product drops to the price you want."],
        ["Verified reviews", "Only buyers whose item was delivered can review it; the seller may reply once."],
        ["Quality grades", "Sellers grade each line with photos; you may dispute a grade once."],
        ["Pay your way", "Paystack, Flutterwave and your IQP wallet; mobile money and other currencies where set up. USDT/USDC through ForgeLayer when switched on.", null, true],
    ] },
    { icon: "🛵", title: "Delivery and pickup", items: [
        ["IQP Rider", "Where a seller has a pickup point, an IQP Rider can bring your order to where you are. You see the fee before you pay; it is held in escrow and paid to the rider when you give your code."],
        ["Bikes, cars and trucks", "Riders deliver on motorbikes, tricycles, cars, vans and trucks. Heavy farm loads only go to riders with a vehicle big enough to carry them."],
        ["Live tracking", "While a rider carries your goods you see them on a map, with distance and minutes left."],
        ["Batched trips", "A rider can carry several deliveries in one trip when the orders are on the way."],
        ["Collect it yourself", "Choose to collect from the seller's pickup point for free. Tap Start my trip and the seller sees you coming, on the order page and in Farm World."],
        ["Rider ratings", "Rate your rider after delivery; riders build a public rating."],
        ["Become a rider", "Apply at rider.iqpbox.com with your NIN, international passport, driver's licence, voter's card or national ID, a photo of it and a selfie. IQP staff check each rider before they can take deliveries."],
        ["Haulage board", "Post a load and get quotes from haulers, or find loads to carry. IQP connects you; haulage is agreed directly.", "haulage"],
    ] },
    { icon: "🌍", title: "Farm World (3D)", items: [
        ["Walk real markets in 3D", "Markets in Nigerian cities, with stalls run by registered IQP sellers. Where we have map data, the streets around them are the real streets from OpenStreetMap.", "world3d"],
        ["Your own home and vehicle", "Signed in, you start the day at your own house near the market with your okada, keke, car or truck parked outside. Ride it to the market."],
        ["Enter buildings", "Houses, shops and warehouses along the streets can be entered."],
        ["Live riders on the streets", "On-duty IQP Riders move through the 3D city from their phones' location, on the vehicle they really use. Your own rider is shown by name."],
        ["Live pickup trips", "When you go to collect an order, you and the seller see your trip in the 3D city."],
        ["Talk while you shop", "Chat with people in the market, message a seller from their stall, or shop with a friend."],
        ["Trade Desk", "Bulk buying, group buys and loads at the motor park, in the market square."],
        ["Market days, billboards and promotions", "Sellers can join market days with an offer, book billboards and promote their stall."],
    ] },
    { icon: "🧑‍🌾", title: "Selling", items: [
        ["List your produce", "Add products with photos and prices; staff check new listings before they go live.", "register"],
        ["Seller dashboard", "Orders, stock, low-stock alerts, payouts and reviews in one place.", "dashboard"],
        ["Payouts to your bank", "Released escrow becomes your balance; request a payout to your bank account."],
        ["Pickup point", "Set where riders and buyers collect your goods; it turns on IQP Rider and Collect it yourself for your buyers."],
        ["Farm page and bag QR codes", "Show your farm, crops and harvest months; print QR labels for each batch so buyers can see where a bag came from."],
        ["Cooperatives and agents", "Sell as a cooperative, or let an agent list for farmers who are not online."],
        ["Export documents", "Help with the papers and checks for selling abroad.", "export"],
    ] },
    { icon: "📈", title: "Information and tools", items: [
        ["Market prices", "Researched Nigerian prices with their source and date. Estimates are never shown as prices.", "prices"],
        ["Farm weather", "7-day forecast for your area with farm reminders.", "weather"],
        ["IQP assistant", "Ask anything about buying, selling or your orders; it can prepare actions that only happen when you press Confirm.", "ai"],
        ["Blog and our story", "News, guides and how IQP Farms works in Ibadan.", "blog"],
    ] },
    { icon: "🔔", title: "Account, safety and access", items: [
        ["Phone and push notifications", "Order, payment and delivery updates on your phone or computer. Turn them on per device."],
        ["Text message codes", "Confirm your number and sign in with a code by SMS."],
        ["WhatsApp order updates", "Updates on WhatsApp if you switch them on.", null, true],
        ["Five languages", "English, Pidgin, Yoruba, Hausa and Igbo for the main screens (non-English text is marked draft until a native speaker checks it)."],
        ["Install on your phone", "Add IQP to your home screen from the browser; it works offline for pages you have opened."],
        ["Partner services", "Pay later, cash advance, storage and inspection through named partners.", null, true],
    ] },
];

const FeaturesPage = ({ setNav }) => React.createElement("div", { className: "afade", "data-page": "features" },
    React.createElement(SH, { title: "Everything IQP Farms does", sub: "A marketplace for farm produce from Nigeria, with escrow, delivery, and a 3D market you can walk through." }),
    React.createElement("nav", { "aria-label": "Feature groups", style: { display: "flex", gap: 8, flexWrap: "wrap", marginBottom: 20 } },
        FEATURE_GROUPS.map((g) => React.createElement("a", { key: g.title, className: "btn btn-g btn-sm", href: "#f-" + g.title.toLowerCase().replace(/[^a-z]+/g, "-") }, g.icon + " " + g.title))),
    FEATURE_GROUPS.map((g) => React.createElement("section", { key: g.title, id: "f-" + g.title.toLowerCase().replace(/[^a-z]+/g, "-"), style: { marginBottom: 28 } },
        React.createElement("h2", { style: { fontSize: 22, margin: "0 0 12px" } }, g.icon + " " + g.title),
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(260px,1fr))", gap: 14 } },
            g.items.map(([t, d, to, cond]) => React.createElement("div", { key: t, className: "card", style: { padding: 18 } },
                React.createElement("h3", { style: { fontSize: 16, fontWeight: 800, margin: "0 0 6px" } }, t,
                    cond ? React.createElement("span", { className: "st st-i", style: { marginLeft: 8, fontSize: 12 } }, "when switched on") : null),
                React.createElement("p", { style: { color: "var(--green-dark)", fontSize: 15, lineHeight: 1.6, margin: 0 } }, d),
                to ? React.createElement("button", { type: "button", className: "btn btn-o btn-sm", style: { marginTop: 10 }, onClick: () => setNav(to) }, "Open →") : null))))),
    React.createElement("p", { style: { color: "var(--muted)", fontSize: 14 } }, "More is on the way. Features marked “when switched on” depend on a partner or a setting and may not be available yet."));

// Homepage band pointing to /features
const HomeFeaturesBand = ({ setNav }) => React.createElement("section", { className: "card", style: { padding: 24, marginBottom: 24 }, "data-home": "features" },
    React.createElement("h2", { style: { fontSize: 24, margin: "0 0 10px" } }, "What you can do on IQP"),
    React.createElement("ul", { style: { margin: "0 0 14px", paddingLeft: 20, lineHeight: 1.8, columns: "2 240px" } },
        ["Buy produce with escrow and a handover code", "Bulk buying, group buys and auctions", "IQP Rider delivery by bike, car or truck, with live tracking",
         "Collect it yourself and let the seller see you coming", "Walk real markets in 3D Farm World", "Sell, get paid to your bank, print bag QR codes",
         "Market prices and farm weather", "The IQP assistant, in five languages"].map((x) => React.createElement("li", { key: x }, x))),
    React.createElement("button", { type: "button", className: "btn btn-p", onClick: () => setNav("features") }, "See all features →"));
