<?php

namespace IqpBox\Http;

/**
 * Server-rendered copy for the content pages and the FAQ (SEO audit, December 2026). Every statement here is one the
 * site already makes elsewhere (terms, privacy policy, the escrow guide, the app's own pages) or a fact about the
 * company it already publishes. Change the facts in one place: the app pages, the terms and this file must agree.
 */
final class SiteContent
{
    public const ADDRESS = ['street' => 'Olofa Village Area, Badeku', 'locality' => 'Ibadan', 'area' => 'Ona-Ara LCDA', 'region' => 'Oyo State', 'country' => 'NG'];
    public const RC = '7644514';   // CAC registration number, given by the owner on 2 December 2026
    public const PHONE = '+234 814 855 9017';
    public const EMAIL = 'info@iqpbox.com';        // the site's main contact address (src/app/00-core.js)
    public const DATA_EMAIL = 'admin@iqpbox.com';   // data requests, as the privacy policy says

    /** path => [title, description, html]. Titles carry " | IQP Farms" added by the renderer. */
    public static function pages(): array
    {
        $addr = 'Olofa Village Area, Badeku, Ona-Ara LCDA, Ibadan, Oyo State, Nigeria';
        return [
            'journey' => ['Our story: from an Ibadan farm to a marketplace',
                'IQP Farms Limited grows cassava, moringa, yam and scotch bonnet in Ibadan, Oyo State, and opened its marketplace so other Nigerian farmers can sell with escrow.',
                '<h1>Our story</h1>'
                . '<p>IQP Farms Limited (Innovative Quality Production) started in Ondo State and moved its headquarters to Oyo State. The mission has stayed the same: bring quality production to Nigerian farms and connect African farmers to buyers at home and abroad.</p>'
                . '<p>We grow cassava, moringa, yam, scotch bonnet pepper and more on our farms in Ibadan. Our first export container carried cassava gari, pepper, tomatoes and moringa powder to Europe.</p>'
                . '<p>We then opened IQP Farms Marketplace so other Nigerian farmers and traders could sell alongside us. Today anyone in Nigeria who grows or trades farm produce can list on it, and every payment is held in escrow until the buyer confirms delivery.</p>'
                . '<p>You can follow the farms on Instagram at <a href="https://www.instagram.com/iqp.2.4/" rel="noopener">@iqp.2.4</a>, browse <a href="/shop">the shop</a>, or read <a href="/blog/how-escrow-works-on-iqp-farms">how escrow works</a>.</p>'],
            'export' => ['Export documents for Nigerian produce',
                'Documents Nigerian produce needs for export to the EU, USA and Gulf: phytosanitary certificate, certificate of origin, EUDR data, FDA prior notice, Halal.',
                '<h1>Export hub</h1>'
                . '<p>The export hub lists the documents buyers abroad usually ask for. Sellers get the documents themselves; IQP Farms gives guidance but does not handle customs clearance and is not responsible for its outcome.</p>'
                . '<h2>European Union</h2><ul><li>Phytosanitary certificate, issued in Nigeria by NAQS (Nigeria Agricultural Quarantine Service)</li><li>Certificate of origin, packing list and commercial invoice</li><li>Fumigation certificate where the buyer asks for one</li><li>EU organic certificate, only if the produce is sold as organic</li><li>For cocoa, palm oil and the other goods the EU Deforestation Regulation (EUDR) covers: the plot location data your buyer needs for their due diligence statement. Check the current EUDR start date with your buyer.</li></ul>'
                . '<h2>United States</h2><ul><li>FDA food facility registration for the facility that packs the food</li><li>FDA prior notice, sent before the shipment arrives (for sea freight, at least 8 hours before arrival)</li><li>Phytosanitary certificate, certificate of origin and bill of lading</li></ul>'
                . '<h2>Gulf states</h2><ul><li>Halal certificate for most processed food</li><li>Conformity certificate where the country requires one, such as SASO for Saudi Arabia</li></ul>'
                . '<p>To find export-ready produce, <a href="/shop">browse the shop</a> or <a href="/b2b">post a bulk request</a>.</p>'],
            'contact' => ['Contact us: phone, email and address in Ibadan',
                'Contact IQP Farms Limited in Ibadan, Oyo State: email info@iqpbox.com, phone +234 814 855 9017, or send a message from the contact page.',
                '<h1>Contact us</h1>'
                . '<p>Send us a message from this page and we reply by email. You can also reach IQP Farms Limited directly:</p>'
                . '<ul><li>Email: <a href="mailto:' . self::EMAIL . '">' . self::EMAIL . '</a></li><li>Phone: <a href="tel:+2348148559017">' . self::PHONE . '</a></li><li>Address: ' . $addr . '</li></ul>'
                . '<p>For a problem with an order, report it from the order page before the escrow payment is released, so the money stays held while we look at it. Questions about your personal data go to <a href="mailto:' . self::DATA_EMAIL . '">' . self::DATA_EMAIL . '</a>.</p>'
                . '<p>Answers to common questions are on the <a href="/faq">FAQ page</a>.</p>'],
            'terms' => ['Terms of use',
                'Terms for buyers and sellers on IQP Farms Marketplace: escrow payments, release after 7 days, disputes, seller duties, 1% seller commission, Nigerian law.',
                '<h1>Terms of use</h1>'
                . '<p>These terms apply to buyers, sellers and visitors on IQP Farms Marketplace (iqpbox.com), run by IQP Farms Limited (RC 7644514), Ibadan, Oyo State. The full terms load below; this is a summary.</p>'
                . '<ul><li>Every payment is held in escrow until the buyer confirms delivery. Each seller’s share of an order is held separately.</li>'
                . '<li>If the buyer has not confirmed delivery 7 days after the order ships, the seller’s share is released, unless IQP Farms has put it on hold because of a dispute.</li>'
                . '<li>Disputes must be filed within 14 days of delivery. IQP staff review the evidence from both sides within 5 business days, and the money stays in escrow meanwhile.</li>'
                . '<li>Sellers list only produce that meets NAFDAC rules and get their own export documents.</li>'
                . '<li>Buyers pay the listed price. IQP Farms charges sellers a 1% commission on each sale, taken from the seller’s share when escrow releases it; nothing is charged on refunded money. The payment provider’s fees may apply.</li>'
                . '<li>The AI advisor gives general guidance and does not replace an agronomist or export adviser.</li>'
                . '<li>The terms are governed by Nigerian law.</li></ul>'
                . '<p>Questions: <a href="mailto:legal@iqpbox.com">legal@iqpbox.com</a>.</p>'],
            'privacy' => ['Privacy policy',
                'How IQP Farms handles your data: what we collect, Paystack and Flutterwave payments, no card details stored, session cookies only, your rights under the NDPR.',
                '<h1>Privacy policy</h1>'
                . '<p>IQP Farms Limited collects what you give us when you register (name, email, phone), when you order (order details, payment references) and when you use the AI advisor, plus browser type, IP address and usage data for security.</p>'
                . '<ul><li>We use it to process orders and payments, run the AI advisor, send order emails and notifications, and meet Nigerian and export rules.</li>'
                . '<li>We share it only with payment providers (Paystack, Flutterwave), logistics partners for tracking, and authorities when the law requires. We never sell personal data.</li>'
                . '<li>Card and bank details are typed on the Paystack or Flutterwave page and never stored by IQP Farms.</li>'
                . '<li>We use session cookies for sign-in only, and no advertising cookies or third-party trackers.</li>'
                . '<li>You can ask to see, correct, export or delete your data by writing to <a href="mailto:' . self::DATA_EMAIL . '">' . self::DATA_EMAIL . '</a>. We reply within 48 hours.</li></ul>'
                . '<p>We follow the Nigeria Data Protection Regulation (NDPR). The full policy loads below.</p>'],
            'ai' => ['AI farm advisor for Nigerian farmers and buyers',
                'Ask the IQP Farms AI advisor about crops, pests, fertiliser, harvest planning, market prices and export documents. Powered by Claude; general guidance only.',
                '<h1>AI farm advisor</h1>'
                . '<p>The IQP Farms AI advisor answers questions about farming and trading produce in Nigeria. Sign in to use it. It runs on Claude, made by Anthropic.</p>'
                . '<p>People use it for:</p><ul><li>pests and diseases, for example cassava diseases in the southwest</li><li>fertiliser schedules and soil management</li><li>harvest and post-harvest checklists for export buyers</li><li>what to do before heavy rain</li><li>which documents an export needs, for example dried ginger to the EU</li><li>how to present products to buyers on IQP Farms</li></ul>'
                . '<p>Its answers are general guidance. Check important decisions with an agronomist, an extension worker or an export adviser.</p>'],
        ];
    }

    /** @return list<array{0:string,1:string}> question, answer (plain text; the page escapes it) */
    public static function faq(): array
    {
        return [
            ['How do I pay, and is my money safe?', 'You pay through Paystack or Flutterwave. The money is held in escrow, not paid to the seller, until you confirm the goods arrived. Card and bank details are typed on the payment provider’s page and never stored by IQP Farms.'],
            ['When does the seller get paid?', 'When you confirm delivery on the order. If you do nothing for 7 days after the order is dispatched and have not reported a problem, the seller’s share is released automatically.'],
            ['What if my order does not arrive or is wrong?', 'Report the problem from your order before the money is released. It stays in escrow while IQP staff look at the case with you and the seller. Disputes must be filed within 14 days of delivery, and staff review the evidence within 5 business days.'],
            ['What happens if I do not pay for an order?', 'An order that is not paid within 24 hours is cancelled and the stock goes back on sale.'],
            ['I ordered from several sellers. Are they paid together?', 'No. Each seller’s share of an order is held separately, so one late delivery does not hold up the others.'],
            ['Does IQP Farms charge a fee?', 'Buyers pay the listed price, with no fee. Sellers pay IQP a 1% commission on each sale, taken when escrow releases their money. The payment provider’s own fees may apply.'],
            ['How do I buy in bulk?', 'Post a request on the bulk buying page with the product, quantity and delivery state. Sellers send quotes, you pick one, and you pay through escrow like any other order.'],
            ['Can I sell on IQP Farms?', 'Yes. Any Nigerian farmer or trader can register as a seller and list produce. Listings must meet NAFDAC rules, and export documents are the seller’s responsibility.'],
            ['Where do the market prices come from?', 'IQP staff record them on market visits. Each price shows the date it was recorded and where. If no one has recorded a price, the board says so instead of guessing.'],
            ['How do I contact IQP Farms?', 'Email info@iqpbox.com, call +234 814 855 9017, or use the contact page. IQP Farms Limited is in Badeku, Ona-Ara LCDA, Ibadan, Oyo State.'],
        ];
    }
}
