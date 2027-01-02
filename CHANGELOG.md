# Changelog

## v15.32 · Found on Bing, DuckDuckGo and Yahoo

- www.iqpbox.com served a second copy of every page, and Bing's robot read only that one. It now leads to iqpbox.com.
- The daily job tells Bing and Yandex about new and changed pages (IndexNow, free, no account). DuckDuckGo, Yahoo and
  Ecosia take most of their results from Bing. `app/Services/SitemapService.php` now lists the pages for both this and
  `/sitemap.xml`, which is unchanged.

## v15.31 · Farm World is sharp on phones

- The phone picture was drawn at 1.25x, which looks blurred on a phone's dense screen, with jagged edges. It is now 1.75x
  (1.25x on Low graphics), with smoothed edges on dense screens (2x and up). Phones still draw 30 pictures a second, and Auto still lowers the
  sharpness first if a phone struggles.

## v15.30 · Farm World runs cool and opens faster; link previews

- **Farm World drew far more than it needed** (owner's report, 1 Jan 2027: slow to load, laptop laggy, phone hot).
  - Phones draw 30 pictures a second and computers up to 60, instead of as many as the screen allows (60 to 144); after
    6 s with no touch it is 15 and 24, back to full on the first touch.
  - The phone view went from 1.3 million to about 0.5 million triangles a picture: Grand Market fruit and crates are
    split into squares and only the near ones drawn, fewer things cast shadows, fewer lifelike people up close.
  - Shadows are redrawn 10 times a second, not with every picture.
  - Nobody is started on High graphics any more (ordinary laptops with Radeon or Iris chips were); it stays in
    Menu → Graphics. The browser is no longer asked for the laptop's gaming chip.
- **Faster opening.** The 23 scripts download side by side instead of one after another, the city map starts straight
  away, the city no longer waits for the 1.3 MB of lifelike people, and the sky's light loads before the materials are
  prepared (each was prepared twice). A graphics change no longer rebuilds every material.
- **Link previews** (WhatsApp, Facebook, Snapchat, X): new pictures for the shop (`og-home.jpg`) and Farm World
  (`og-world.jpg`), and every page now gives the picture's size, type and description, which apps need to show it on
  the first share.
- Tests: `tests/world_pace.py`; `tests/php/LinkPreviewTest.php`.

## v15.29 · Meta API version for WhatsApp and Facebook sign-in

- WhatsApp order updates called Meta's Graph API v21.0, which Meta removes on 21 January 2027, and Facebook sign-in
  called v19.0, already retired. Both now use v25.0, which Meta lists as available until July 2028.

## v15.28 · Monthly prices stay current until the next month is out

- **Price age.** The price strip and board went by the day a price last changed, so correct monthly prices would have
  read "DELAYED · prices may be outdated" after a day and been greyed out after a week. An imported price now counts as
  current for about 100 days from the 1st of its month (staff prices: 7 days, as before), and the strip goes by when
  the source was last checked: "UP TO DATE" within 30 hours.
- **"Don't use" is remembered.** A refused price came back for approval every day; only a revised price does now.
- **WFP downloads are retried.** A file that failed to download was marked as read and skipped until WFP's next update;
  it is now tried again the next day, and Admin → Market Prices says "WFP did not answer".
- **The 90-day clean-up keeps each crop's newest price**, which it would have deleted if the price hadn't changed.

## v15.27 · Fixes from the 1 January check of all five sites

- **The admin opens only at iqpbox.com.** The admin folder's own rewrite rules replaced the site's, so the rider
  subdomain also served the admin sign-in at rider.iqpbox.com/admin/. It now sends every /admin link there to
  iqpbox.com/admin/.
- **The daily prices reach HQ and the Prices page.** The World Bank and WFP prices went only to the home-page board;
  the /prices page and HQ's price watch (Bisi, Wednesdays) read the per-product checked prices alone. Both now also get
  the imported prices for crops with no checked price: on /prices in their own group, "Nigeria market averages",
  dated by month and linked to each dataset, with the World Bank figures called estimates; in the Partner API with the
  plain crop name ("Eggs", "Palm oil") and the unit on its own, so HQ can match them with listings.
- **The price ticker says what it shows.** "LIVE · Farm-gate prices · admin-verified" became "TODAY · Market prices ·
  World Bank, WFP and IQP checks"; crop names were dark on the dark strip and are now light; each price shows its unit
  and an unchanged price no longer shows "— 0". The public price list's top-level source is now "per price".

## v15.26 · Market prices fill in by themselves

- **Prices from official sources, every day.** A daily job reads the World Bank's Real-Time Food Prices for
  Nigeria (the national average of 73 markets, monthly, revised weekly) and WFP's food prices on HDX (for tomatoes,
  palm and vegetable oil, cowpeas, sugar and fruit, which the World Bank doesn't carry; WFP's recent figures come from
  Borno and Yobe markets, and the source line says so). No keys are needed. Each price is turned into ₦ per kg
  (per crate of 30 for eggs, per litre for oils) from the unit the source gives, and carries its source and month.
- **Nothing odd goes live by itself.** A price that moved more than 30% from the one showing, or sits more than 3
  times away from the median of 3 or more live IQP listings of that crop, waits in Admin → Market Prices with the
  reason; staff choose "Use it" or "Don't use" (both are in the audit log). The owner is notified when prices wait.
- **Staff prices win.** A price typed in by staff in the last 14 days is never replaced by an import, and the same
  price is never stored twice.
- **"Check prices now"** in Admin → Market Prices runs the check at once and shows the last run, including any
  source that didn't answer. The price table now shows each price's source.
- **The home-page price board** shows each price per kg (crate, litre) and, where 3 or more sellers list that crop by
  the kg, "On IQP now" with their median price.
- Database: `053_market_price_feed.sql` adds `market_price_held`.
- The public price list (`api/market.php`) now carries `per` (kg, crate, litre) and `iqp_now`, so the home-page board
  shows eggs per crate. In Admin the Change column shows "—" for no change instead of "▼ ₦0.00".
- A stray "}" after the end of the admin page showed at the bottom of every admin screen; removed.
- Sources: World Bank Real-Time Food Prices (free for commercial use with credit; no endorsement implied) and WFP via
  HDX (CC BY-IGO).

## v15.25 · Fixes from the 31 December check of all five sites

- **Product views are counted.** Nothing wrote `product_views`, so "Product views" on the admin dashboard, in reports
  and on HQ was always 0. Opening a product page now counts one view per visitor and product every 30 minutes;
  search engines and other bots are skipped; the visitor's address is kept only as a keyed hash.
- **Admin top bar on narrow screens.** Under 760 px "IQP Farms Limited" ran into "Dashboard" and "Sign out" was pushed
  off the screen; there the logo now stands alone and every link fits.
- **Admin scripts are versioned by file date** (admin-fit.js, admin-motion.js), so a new copy reaches browsers at once.
  Neither file had been uploaded with v15.12: admin-motion.js was missing on the live site (the admin's glass press
  effects and page glides never ran) and admin-fit.js was the older copy. Both are in this upload.

## v15.24 · Password strength, faster photo uploads, add-to-cart feedback, a new admin dashboard (31 December 2026)

- **Passwords:** a live strength meter under the password box on sign-up and password reset (Too weak → Strong), with
  the rules ticked off and "Suggest one" (three words and a number, from the browser's secure random source). The
  server now refuses the most-guessed passwords (password1, qwerty2024, Lagos2026, 12345678a…), whatever digits or
  symbols are added to the ends. The app and the server share one list. Tests: PasswordCommonTest.
- **Photo uploads:** photos are shrunk on the phone before sending (1600 px, WebP or JPEG), often 5–10 times smaller,
  so camera photos over the 5 MB limit no longer fail. A real progress bar shows at the bottom of the screen. If the
  connection drops, the upload tries again by itself (3 tries), then offers "Try again". Used for new and edited
  listings, review photos, order handover photos, message photos and videos, and quote samples.
- **Add to cart:** the pressed button reads "Added ✓" for a moment and the cart count pops; the flying picture stays.
- **Admin dashboard,** in a glass layout: four KPI tiles (paid sales, orders, new sign-ups, product views for the last
  30 days, each with the change on the 30 days before and a small trend line); a 30-day chart that switches between
  Sales and Orders; and Today: sales against an average day, today's figures, and sales by hour. The older figures
  are under "More figures". `admin-ui.js` is now versioned by its file date, so browsers pick up changes.

## v15.23 · Farm World gets IQP HQ's controls; security audit fixes (31 December 2026)

- Quick-jump buttons along the bottom of Farm World, like IQP HQ's floor list: Start, the Grand Market, every market
  and landmark in the city. One tap takes you there, facing it; the place you are nearest is highlighted.
- On phones, IQP HQ's walking pad (hold ▲ ◀ ▶ ▼) replaces the round joystick while on foot; the joystick returns
  while driving. Chat sits just above the quick-jump buttons.
- Touch: a pinch only zooms (it no longer spins the view or walks you to where the fingers lifted); taps allow a
  little finger movement and ignore long presses.
- Phones render without antialiasing and at up to 1.25× pixels on Medium, as IQP HQ does, so the world stays smooth.
- Security audit: the PHP version no longer shows in response headers on blocked paths; cached data is read back
  without allowing objects; the service workers (sw.js) are always checked for a new version.

## v15.22 · Security signals for IQP HQ's Cyber Watch floor (30 December 2026)

- The partner API's business topic `security` (same "business totals" permission) gives IQP HQ counts only: one-time
  codes sent in the last hour against the cap and whether sending is paused (and since when), failed sign-ins in the
  last day and how many accounts and addresses they came from, and which health checks are failing. Never emails,
  phones or addresses. Tests: SecurityTopicTest.

## v15.21 · Farm World no longer freezes while a big city opens (30 December 2026)

- The city's 3D shaders are compiled in the background before its first frame, with "Getting the city ready…" on
  screen. Compiling them all on that frame froze big cities (Chrome's "Page Unresponsive" in Ibadan, owner's
  report): the longest freeze in Ibadan went from 5.2 s to 2.1 s in testing. Script version 26.

## v15.20 · Farm World starts faster; the menu scrolls; migrations run every statement (30 December 2026)

- **Menu:** on short phone screens the Farm World menu scrolls, so "Back to the marketplace" can always be reached.
- **Faster start:** the "is this on a road?" check, run thousands of times while a city is built, now looks only at
  nearby street segments (same answers, about 290× faster); the longest freeze at start went from about 2.0 s to 1.4 s
  in testing. The Grand Market's ~4,000 produce heaps use a simpler ball: a third fewer triangles every frame.
- **Fresh files:** the Farm World script and style versions are raised (v15.18 forgot), so browsers and the site cache
  fetch the new files instead of keeping week-old copies.
- **Migrations:** `scripts/migrate.php` no longer skips the first statement after a file's comment header (separate
  pull request; on the live site 051 and 052 were completed by hand on 30 December).
- Tests: tests/world_v1520_ui.py.

## v15.19 · Limits on one-time codes (30 December 2026)

- **Security:** sign-in codes (text or email), phone verification codes and password-reset emails now go through one
  guard: at most **3 per phone number or email in any hour**, whatever IP the requests come from or what they are for.
- **Site-wide cap:** above `OTP_HOURLY_CAP` codes an hour (default 300), sending pauses for everyone and the owner gets
  an email and a text, once. It stays paused until the CEO presses **Resume** in Admin → Settings. Staff can still get
  their own sign-in codes, so the owner is never locked out (the 3-an-hour limit still applies to them).
- Password reset never tells anyone whether an email has an account: a refused request gets the usual answer.
- Health watch shows code sending (paused, or near the cap). Only a keyed hash of each phone or email is stored; rows
  are deleted after two days. Migration 052. Tests: OtpGuardTest.

## v15.18 · Sellers in the Grand Market, and a busier Farm World (30 December 2026)

- **Grand Market stalls for sellers:** the ~1,000 stalls in every city's Grand Market can now be claimed by sellers on
  the same terms as the market squares (registered seller, at least one live product, one stall per market, stall
  limit per seller). A claimed stall shows the seller's name board, their colours, and cards with their newest four
  products and prices on the counter; tapping it opens the usual stall panel (products, chat, offers, directions).
  Walking up to a free stall shows "Open stall · Sellers: tap to claim it". One moving tap target serves all of them.
- **At the gate:** a board with today's checked market prices, and a ticker of real paid orders at stalls in the city
  (buyers never named).
- **Busier:** more shoppers (also in the Grand Market's aisles), more traffic, and delivery bikes with cargo boxes. All
  of it is ambient scenery, as before; real IQP Riders are still the labelled vehicles.
- **Fixed:** vehicles no longer start on top of each other after a junction; empty parts of the stall panel no longer
  show the word "null".
- Migration 051 (stall numbers past 127). Tests: GrandMarketTest, tests/world_v1518_ui.py.

## v15.17 · Social sign-up fix (30 December 2026)

- **Fixed:** about one new Google, Facebook, Apple or TikTok sign-up in eight failed with "Bcrypt password must not
  contain null character". New social accounts get a random hidden password, which was made from raw random bytes;
  it is now made from text, which bcrypt always accepts.
- Tests: a new HiddenPasswordTest guards against raw bytes being hashed again, and CommissionTest now compares money
  as money (26 and 26.0 are the same amount).

## v15.16 · Support and marketing data for the owner's IQP assistant (30 December 2026)

- **Business totals** gain `topic=top-products`: the five best sellers by paid value in the period, and up to five live
  listings in stock that haven't sold, for IQP HQ's marketing agent (Amara). Product names and totals only.
- **Business totals** also gain `topic=escrow` (money held for buyers, the disputed part, money released) and
  `topic=people` (new buyers and sellers, active sellers, approved and online riders). Whole numbers only.
- New key permission **open disputes** (`resource=support`), for IQP HQ's support agent (Tolu): open and in-review
  disputes with what was reported, the order and its items, and both sides by role and first name only. No emails,
  phones, addresses or surnames. Never ticked by default; Admin → Partners.

## v15.15 · Business totals for the owner's IQP voice assistant (29 December 2026)

- Partner API keys can now be given a third permission, **business totals**, for the owner's IQP voice assistant only:
  `GET /api/v1/partner.php?resource=business&topic=orders|rider-jobs|payouts|disputes[&period=today|week|month]`.
  It returns whole-number counts and naira sums (paid orders and their value, orders still to deliver, rider jobs by
  status, payouts paid, open disputes) and nothing personal: no names, contacts, order references or account numbers.
  Never ticked by default; creating such a key needs the CEO's approval like any key. Admin → Partners.
## v15.14 · Animation on every page; clearer header and bottom bar (22 December 2026)

- Home: the headline arrives word by word; the plantain sign is tinted glass with a slow light sweep; the price board
  is smoked glass and its rows slide in; the background light drifts slowly.
- Every page: sections, cards, product tiles and tables rise into view as you scroll (tiles one after another), and
  figures count up when they appear. Nothing already on screen is hidden.
- Header and bottom bar are nearly solid white again (only a hint of glass), so the logo, icons and labels stay clear.
- The site tells browsers it is light-only, so automatic dark modes leave its colours alone.
- Home headline punctuation fixed ("Fresh from the farm, paid through escrow.").

## v15.13 · Face ID and social sign-in; security checklist fixes (22 December 2026)

- Sign in with Face ID, a fingerprint or the phone's screen lock (passkeys). Add it in Dashboard → Account; then
  "Use Face ID or fingerprint" on the sign-in page. Works on iqpbox.com and rider.iqpbox.com. Admins keep password + code.
- Continue with Google, Facebook, Apple or TikTok: each button appears once its keys are in .env (see .env.example).
  Google and Apple join an existing account with the same confirmed email; Facebook and TikTok connect from Account.
  Not yet tried against the providers' live services.
- Security: a double tap on "Place order" can no longer make two orders; a wallet credit writes the ledger and the
  balance together; a payout is changed only if nobody changed it a moment before; every uploaded photo is saved
  again so hidden data (GPS place, phone model) is removed; the admin runs no inline script, so its
  Content-Security-Policy no longer allows 'unsafe-inline' scripts.
- Database: migration 050 (passkeys, social_logins).

## v15.12 · Glass look and motion on every press (22 December 2026)

- Marketplace: frosted-glass header and bottom bar over a soft field of light; cards as clear panes with depth.
- Every press answers: buttons sink and spring back, a ripple grows from the finger, Android phones give a tiny tap.
- Pages glide in and out (forward and back), product cards tilt in 3D toward the mouse with a soft light.
- Sign in / Create account: a glass card with rolling hills (forest, leaf, gold) that change shape between the two,
  a sliding switch, and form rows that arrive one after another.
- Add to cart: the product picture flies into the cart, which bounces. Loading screens shimmer instead of "Loading…".
- Admin: glass sidebar and top bars, a sliding pill on the current page, ripples, 3D tilt on figure cards, page fade.
- All motion stops for people who ask their phone or computer for less motion.

## v15.11 · CEO approvals, staff roles, more ID types, Back buttons (21 December 2026)

- Two-person approvals: when a staff admin pays out, releases or refunds escrow, decides a money dispute, marks a
  payment by hand, refunds an order, changes a user's role, an exchange rate, a crypto payment, a partner API key or
  rider pay, nothing happens yet: the CEO gets a notification and approves (it is then carried out as the CEO, with every
  normal check) or declines with a reason. Admin → Approvals. The CEO acts at once.
- Staff roles: Support, Operations, Content, Finance officer. A role limits which admin pages and actions a staff member
  has; no role = all staff work, as before. Settings, Go-live, Audit trail, AI, Business OS, Finance and HR are CEO-only.
  The CEO sets roles in Admin → Approvals → Admin team.
- Riders may apply with a NIN, international passport, driver's licence, voter's card or another country's national ID.
- Seller ID check (Dojah, when switched on): NIN, BVN, international passport (with surname), driver's licence or
  voter's card. Not yet tried against Dojah's live service.
- A Back button at the top of every page of the marketplace, on every Rider app tab except Home (the phone's back
  gesture works too), and in Farm World.
- Database: migration 049 (users.staff_role, admin_approvals, riders.id_type, identity_checks.id_type wider).

## v15.10 · Admin money pages tell the truth; Business OS tidy (19 December 2026)

- Business OS and Finance count IQP's real income: the commission (and what is still to come from escrow), less
  rider bonuses IQP pays. Sales are shown as the sellers' money. Profit = commission − rider bonuses − expenses −
  payroll (it used to subtract from total sales).
- Business OS pages no longer show the shop's header and menu on top of the admin header.
- Big figures in Business OS cards stay on one line and shrink to fit; AI insight previews show plain text.
- Rider daily-target bonus counts the Lagos day, not the database server's day.
- Full admin review written up (admin panel inventory, CEO-only vs staff, Business OS plan, next features).

## v15.9 · Fonts that fit, a bell that follows, clear tip/rating wording (19 December 2026)

- Big numbers (Total spent, Wallet balance, payouts balance, every stat card) shrink to fit their box at any size,
  from ₦0 to hundreds of millions, on phones and desktops; product prices wrap instead of spilling out.
- Header on phones: the name stays on one line ("IQP Farms" under 380 px), the tagline shows from 520 px; the cart
  count no longer covers the word "Cart"; bottom-bar labels fit on 320 px phones.
- The notification bell count updates when you read one, mark all read, change page, and every minute.
- On the order page, sellers and staff now read "The buyer rated …" and "The buyer tipped … (it goes to the rider)"
  instead of "You rated / You tipped"; the rider gets a notification when rated.
- Tests: PHP 341 passed; browser 131 passed.

## v15.8 · Rider dispatch like Glovo; Farm World grand markets, billboards, real markets, city styles (19 December 2026)

- **Dispatch** (migration 048, `RiderDispatchService`):
  - When the buyer pays for rider delivery, the seller is told to pack; the order page shows "The seller is packing".
  - The seller taps **📦 Ready for pickup**. The delivery is then offered to ONE rider at a time: the best suitable
    online rider (vehicle big enough, room for another delivery, confirmed phone, licence valid), higher level or
    on-shift riders first, then the nearest. The rider sees a "FOR YOU" card with a 45-second countdown and a buzz,
    and taps Accept or Decline. Riders with automatic accept take it at once.
  - Declined or unanswered offers move to the next rider; the search widens 5 → 10 → 20 → 40 km. After 3 offers, or
    when nobody is in reach, the delivery is also listed for every nearby rider.
  - 15 minutes after ready with no rider: IQP adds a boost to the fee (Admin → IQP Riders, ₦200 by default, 0 = off),
    paid to the rider with the fee.
  - 60 minutes: the seller, the buyer and IQP staff are told. From 20 minutes the seller may tap **🚚 I'll deliver it
    myself**; the buyer then gets the rider fee back in their IQP wallet.
  - Timers run on every rider poll (every 8 s while online) and in `cron/reconcile_payments.php`. Deliveries already
    waiting when the migration runs stay open to every nearby rider.
- **Farm World**:
  - 111 more real markets in 32 cities (migration 045), e.g. Ibadan 16 (Oja'ba, Oje, Gbagi, Bere, Ogunpa, Aleshinloye,
    Sango, Mokola…), Lagos 21 (Balogun, Idumota, Oshodi, Ladipo, Alaba International, Computer Village…), Abuja 11.
  - A **Grand Market** of about 1,000 stalls in long covered sheds in every city (scenery; sellers' real stalls stay
    in the market squares), and about **100 "Advertise here" billboards** per city along the roads (tap to book).
  - Each city has its own look (Ibadan brown roofs, Lagos dense and coastal, Abuja green and planned, the north
    mud-plaster and dust, Port Harcourt/Calabar wet and green, Jos stone), a bigger default view, and traffic that
    keeps its distance, waits at junctions and never drives through other vehicles.
- Tests: PHP 341 passed (new RiderDispatchTest); browser 131 passed (new `tests/e2e/test_v158.py`); world v15.2,
  v15.4, v15.5 and new v15.6 suites pass.

## v15.7 · IQP Rider: tips, bonuses, shifts, busy areas, help chat, levels, automatic accept (19 December 2026)

Features riders know from delivery apps such as Glovo, all on real data (migration 046):
- **Tips**: after delivery the buyer can tip the rider from the IQP wallet (₦200 / ₦500 / ₦1,000 or any amount from
  ₦100 to ₦20,000, once per delivery, within 7 days). All of it goes to what the rider can withdraw.
- **IQP bonuses** (Admin → IQP Riders → Bonuses and shifts; 0 = off): a rush-hour % on the fee for chosen hours,
  and a daily-target bonus. Job cards show the fee including the rush bonus; earnings show bonus and tip lines.
- **Shifts** (new Shifts tab): book 2-hour slots for the next 7 days, optional cap per slot, cancel up to 1 hour before.
- **Busy areas** on the rider map: where deliveries were posted in the last 14 days (open ones count more).
- **Help from IQP**: a chat between the rider and IQP staff (Profile); staff reply in Admin → IQP Riders → Rider help
  messages, and the rider gets a notification.
- **Levels**: Bronze, Silver (10 deliveries, 4.2★) and Gold (50 deliveries, 4.6★). When a higher-level rider is
  online, they see a new delivery up to 30–60 s earlier; a booked shift counts one level up; nobody waits otherwise.
- **Automatic accept**: while online, a new delivery within 5 km that fits the vehicle is taken for the nearest rider
  who switched it on.
- **Licence expiry**: riders add the date; reminders 30 and 7 days before (daily cron); no going online once expired.
- Tests: PHP 336 passed (new RiderExtrasTest); browser 129 passed (new `tests/e2e/test_v157.py`).

## v15.6 · Riders get the orders, address search, a tidy order page (19 December 2026)

- **Why the rider did not get the order (owner's test, 19 Dec):** the seller account had no IQP Rider pickup point
  saved (taking the location only filled the form; it still needed "Save"), so checkout could not offer a rider and the
  order went out as "Delivery arranged by the seller". No rider job existed to send.
  - Setting the pickup point is now one step: "📍 I am at the pickup point now" saves it, or "🗺️ Search or pick on
    the map" finds the shop, street or market by name and saves it.
  - Sellers without a pickup point see a warning on the card, and get a notification (at most once a day) when a
    buyer wanted a rider for their goods.
- **Address search on the maps**: the buyer's "Pick the place on a map" and the seller's pickup map have a search
  box (street, area, market, landmark) powered by OpenStreetMap's Nominatim through our server (Nigeria by default,
  app setting `geocode_countries`; answers cached 30 days; one request a second as Nominatim asks).
- **Order page in a clear order**: progress first, then what to do now (rider, collection, handover code), then the
  summary and the escrow side by side, then quality grade, buy again and partner services. The "Track any order"
  box is gone from the order page (it lives on the tracking page).
- **Escrow card tells the truth**: "held", "part paid", "released to the seller", "refunded" or "not paid yet", from
  the real escrow; only the buyer gets Confirm delivery / Report a problem, and Confirm shows only once the order is
  shipped (with a confirmation question). Sellers see "Paid to your IQP balance (less the 1% IQP commission)".
- **Quality grade**: the seller's photos are big thumbnails on their own row; disputing is a separate small
  "Disagree with this grade?" link that opens the reason box with Send and Cancel, so nobody disputes by accident.
- **Payouts** read Requested → Processing → Paid (was "Being sent").
- Tests: PHP 329 passed (new GeocodeTest); browser 127 passed (new `tests/e2e/test_v156.py`).

## v15.5 · Farm World: real building shapes and heights, live data, realistic camera, cinema mode (18 December 2026)

- **Every building on its real outline, near and far.** The far town (beyond 330 m) used to be plain boxes; it now uses
  the same real OpenStreetMap shapes. All of them are solid out to the edge of the walkable town; roads stay free.
- **Heights and roofs.** Where mappers recorded storeys, height or roof shape, Farm World uses them (measured). Where
  nothing is recorded (most buildings in Nigerian cities today), the height and roof come from the building's type
  and size (estimated): houses get hipped corrugated roofs in Ibadan browns and zinc greys, flats and offices flat
  roofs with a parapet and black water tanks, churches a steep gable, mosques a dome and minaret, warehouses a low
  metal gable. Walls get the red-earth splash band rain leaves at their foot. Hover the "Streets & buildings ©
  OpenStreetMap" note, or open Live data, to see how many heights are measured and how many estimated.
- **Live map detail from OpenStreetMap** (`OsmDetailService`, `?action=osm_detail`): the server reads each city's
  building types, storeys, heights, roofs, colours and names, named places (banks, schools, shops…) and mapped trees
  from the Overpass API, saves `world/tiles/live/<city>.json`, and `cron/daily.php` refreshes up to 3 cities a day
  (missing or 30+ days old). The first visitor to a city triggers the first read; the world opens without it after
  7 s and uses it on the next visit.
- **Real names over real places**: the 14 nearest named places within 140 m float above them as you pass.
- **Live weather, more of it**: wind speed and direction blow the rain and the clouds the real way; real visibility
  (harmattan dust) closes the view; the weather is re-read every 10 minutes while you are in the city.
- **Menu → 📡 Live data**: local time and sun, weather now with its source and time, the map's measured/estimated
  split and date, people in the city, IQP Riders on the road, latest sales. Every line says where it comes from.
- **Realistic camera**: the camera now follows on critically damped springs with a little lag, looks ahead of a
  moving vehicle, has a slight hand-held drift (engine shake in vehicles, rotor buzz in the helicopter), and the lens
  widens with speed. Turned off for people who ask their device for reduced motion.
- **🎬 Cinema mode (V)**: a virtual camera crew films you while you keep playing: low tracking shots, side dollies,
  crane shots over the rooftops, street cameras you drive past, slow orbits when you stand still, drone shots in the
  air; hard cuts every 5–9 s, 2.39:1 letterbox, longer lenses. Esc leaves.
- Tests: PHP 327 passed (new `OsmDetailTest`); `tests/world_v155_ui.py` (detail, measured/estimated, roofs, labels,
  wind/visibility, Live data, cinema) and the v15.2/v15.4 world suites pass.

## v15.4 · Seller commission, notifications, rider fixes, helicopter and solid buildings in Farm World (18 December 2026)

- **IQP earns 1% from the seller, not the buyer.** Checkout no longer adds a "Platform Fee": the buyer pays the goods and
  delivery only. When escrow releases money to a seller, a COMMISSION entry of 1% of what was released goes to IQP
  (Admin → Settings → "Seller commission", 0–20%). Example: a ₦25,000 sale releases ₦25,000; the seller keeps ₦24,750
  and IQP earns ₦250. The seller's payouts page shows the commission line. Terms updated (version 2026-12-18) and every
  seller gets a one-time notification about it (migration 043). Admin dashboard tiles: "Sales (paid)", "IQP commission",
  "Commission to come" (held escrow × the rate); the profit estimate now uses commission, not the sales total.
- **Notifications open what they are about.** Tapping one marks it read on the server and goes to its page (order,
  payouts, messages…), old `/?tab=order-detail` links included; migration 044 rewrites old links to `/orders/<ref>`.
  Read ones stay read after reloading. Order pages show the order date again.
- **No more server text flashing before the app.** The text the server sends for search engines stays hidden behind
  the IQP logo and a spinner while the app starts; it shows only if the app has not started after 8 seconds.
- **"Deliver to where I am now"** gives a clear reason when the phone refuses (with the iPhone settings path) and tries
  a lower-accuracy fix before giving up; a new **"Pick the place on a map"** lets the buyer tap the delivery place.
- **Wallet and stat cards fit phones**: long naira figures shrink to fit instead of running off the card.
- **IQP Rider app**: the selfie is taken with the live front camera (take / retake), not picked from the gallery; a
  rider whose application is being checked gets the full app with a "Being checked" chip.
- **Farm World**
  - Real building outlines from the street map are now solid shapes (no more walking through houses beyond the
    centre), while every road stays passable. You never start, park or get out inside a building.
  - **Helicopter**: a public helipad next to the main market ("anyone can fly"), and Helicopter as a choice for your
    own vehicle. Space or ⬆️ climbs, Shift or ⬇️ descends, W/S forward and back, A/D turn; fast flight above the
    rooftops, slow below them, no taxiing on the ground, no landing on roofs or in markets, and you get out only
    after landing.
  - Cinematic lens: the view widens smoothly with speed and in the air; the camera follows your height.
- Tests: PHP 323 passed; new `tests/e2e/test_v154.py` (notifications, no buyer fee, loading screen, map pick, live
  selfie) and `tests/world_v154_ui.py` (roads free, buildings solid, full helicopter flight) pass.

## v15.3.2 · Riders can confirm their phone later (18 December 2026)

- While text messages are not working yet (Termii and Twilio verification pending), a new rider taps "Confirm later and
  continue", sends their application and uses the app. A yellow "Confirm your phone to start deliveries" card replaces
  the GO button until the number is confirmed.
- The rule now lives on the server: going online and accepting a delivery need a confirmed phone (`RiderService::
  phoneConfirmed`), whatever the page does.
- Two ways to confirm: the texted code (once texts work), or IQP staff in Admin → IQP Riders: "I called them: phone
  confirmed" (asks "Did you call … and speak to …?", logged in the audit trail, the rider is notified).

## v15.3.1 · Create your account inside IQP Rider (18 December 2026)

- rider.iqpbox.com now has its own sign-up ("New rider? Create your account"): name, email, phone (Nigeria), password and
  the Terms/Privacy acceptance, without leaving for iqpbox.com/register. The account is a normal IQP account; the app then
  asks for the phone code (when texts are set up) and the rider documents. `api/auth.php?action=me` now also returns the
  current Terms version for apps that sign people up.

## v15.3 · Sign-in codes, seller farm journeys, new rider app look, Farm World fix (18 December 2026)

- **Sign-in codes on new devices.** After the password, a phone or computer not used for this account in the last 30
  days enters a 6-digit code. By default it is **emailed**; in Dashboard → Account → Sign-in security a person can switch
  to an **authenticator app** (Google Authenticator, Microsoft Authenticator…; QR code or key, secret stored encrypted
  with APP_KEY, a code cannot be used twice) or, with a confirmed phone, a **text message**. "Remember this device for
  30 days" (only a hash of the device token is stored); remembered devices can be listed and forgotten; a new password
  forgets them all. Works on iqpbox.com and rider.iqpbox.com. Staff can switch it off in Admin → Settings (for example if
  email stops working). Admin sign-in keeps its own authenticator step. Migration 041.
- **Phone optional.** A phone number is no longer needed to sign up, buy or list produce; it is used for alerts,
  notifications and (if chosen) texted sign-in codes. IQP Riders still confirm their phone, because buyers call them.
- **Seller farm journey.** Dashboard → Farm journey (and the "My farm journey" quick action): sellers paste links to
  posts from their own Facebook, Instagram, TikTok, YouTube or X and add their profile pages. Buyers see them on the
  seller's page **/farm/<id>**, browse all sellers at **/farm** ("Farm journeys" quick action for buyers), and reach them
  from the farm section of a product page and the seller's Farm World stall. A post loads from the platform only when
  the buyer taps "Show here" (iframes from hosts allowed in the Content-Security-Policy; TikTok and X added). IQP's own
  story stays on /journey ("Our story"). Migration 042.
- **IQP Rider, new look.** Courier-style app: dark header with online status, today's earnings strip, a live map with
  your position and your stops, a big GO button to go online, order cards (fee, distance, load, pickup → drop-off route),
  a three-step tracker on each order, earnings with the last 7 days as bars, and a Profile tab (rating, notifications,
  sign out). All earlier functions are unchanged.
- **Farm World fix.** Pressing Drive while the door of a building was fading in left you "inside" with the street
  hidden (an empty sky). Driving now cannot start indoors or during the fade.
- Directory listings stay off (`Options -Indexes`); the live server was showing a file index of /rider/ because its
  .htaccess was older than v15.1.
- Tests: `LoginVerifyTest` (9), `FarmJourneyTest` (3), e2e `test_login_verify.py`, `test_farm_journey.py`, the e2e sign-in
  helpers now enter the emailed code like a person, two new Farm World checks.

## v15.2 · Farm World homes and vehicles, live riders in 3D, collect it yourself, trucks, Features page (18 December 2026)

- **Trade Desk off the road.** The desk now stands in the market forecourt and every placement is checked against the
  generated and real roads (`FW.build.onRoad`). **24 stalls** per market (migration 039).
- **Bigger city.** Real streets are drawn out to 900 m from the market (buildings in detail to 330 m), ground 2.6 km.
- **Your home and vehicle.** Signed-in visitors get their own house near the market (the same one every visit) with
  their okada, keke, car or truck parked outside, and start the day there (menu → 🏠 My home & vehicle). Houses, shops
  and warehouses along the streets can be entered (F / tap at the door); towers stay closed. Others see you at your
  front door while you are inside.
- **Live IQP Riders in Farm World.** On-duty riders with a position from the last 10 minutes move through the 3D city
  on their real vehicle (bike → okada, tricycle → keke, car, van → danfo, truck → lorry). Everyone sees them as
  anonymous "IQP Rider" with what they are doing, position rounded to about 10 m; the buyer and seller of an order
  and the rider see the rider's name and the order. Needs a city built from real streets (`world/tiles`).
  `api/world.php?action=movers`, `LiveMoversService`.
- **Collect it yourself.** At checkout a buyer can collect from a seller's pickup point for free (never the same
  seller as a rider). On the order page "Start my trip" shares the phone's position about every 15 s while the page or
  Farm World is open; the seller sees distance, minutes and a map, and in Farm World sees the buyer coming. The seller
  enters the buyer's 6-digit code to finish: that records dispatch and handover and starts the escrow release.
  Migration 040 (`self_pickups`), `SelfPickupService`.
- **Trucks and large loads.** New rider vehicle: Truck. Loads are weighed from kg and litre items; each vehicle is
  offered only loads it can carry (bike 60 kg, car 150, tricycle 300, van 1,000, truck 15,000) and accepting a
  heavier job is refused. Loads over 150 kg use **large-load rates** set in Admin → IQP Riders; until staff set them
  (base fee above 0) large loads are not offered IQP Rider at checkout.
- **Features page** at /features, linked from the homepage, the header menu and the footer: what the system does
  today, with partner-dependent features marked "when switched on".
- Tests: `tests/php/SelfPickupTest.php` (8), `tests/e2e/test_self_pickup.py`, `tests/e2e/test_features_page.py`,
  `/features` in the accessibility check, `tests/world_v152_ui.py` (27 checks incl. live riders).

## v15.1 · IQP Rider on rider.iqpbox.com, live tracking, push notifications, trips, ratings, phone app builds (18 December 2026)

- **rider.iqpbox.com.** The rider app now lives on its own address, with its own sign-in (email + password, texted code
  when the account uses one), phone confirmation inside the app and Sign out. In cPanel the subdomain **shares the
  document root** with iqpbox.com; `.htaccess` serves the rider app for the `rider.` host. iqpbox.com/rider/ redirects
  there. DNS: CNAME rider → iqpbox.com (Cloudflare, proxied) was added on 18 December. `riderUrl()` / `RIDER_URL`.
- **Live tracking.** While a rider carries a buyer's goods, the rider app reports its position every 15 s and the
  buyer's order page shows a map (Leaflet, OpenStreetMap tiles; `MAP_TILE_URL` switches provider) with "about N min
  away". Before pickup and after delivery nothing is shared; a position older than 10 minutes is not shown as live.
- **Push notifications** (Web Push, VAPID, encrypted with PHP's OpenSSL; no Composer). Every in-app notification is also
  pushed to devices where the user turned it on: Notifications page on the site, Earnings → Account in the rider app.
  Online riders within 15 km of a pickup get "New delivery near you" when an order is paid. Works in Chrome / Edge /
  Firefox and in the Android apps; on iPhone for apps added to the Home Screen (iOS 16.4+). Keys: VAPID_* in .env
  (`php scripts/vapid_keys.php`), else made once and kept in the database. The cron resends what failed.
- **Several deliveries in one trip.** Jobs whose pickup is close to one the rider is collecting are marked "Fits your
  trip" and listed first; My jobs shows the stops in order (each drop after its pickup) with one multi-stop directions
  link. A rider may carry up to the admin's limit (3 by default).
- **Rider ratings.** After delivery the buyer gives 1-5 stars and an optional comment (once, within 14 days). Riders see
  their average and recent comments; Admin → Riders shows averages; 1-2 stars alert the admin.
- **Phone apps.** Store-ready manifests and icons (maskable; a distinct IQP Rider icon). Android: Trusted Web Activity
  configs (`mobile/android/<app>/twa-manifest.json`, packages com.iqpbox.app and com.iqpbox.rider) and a GitHub build
  (`.github/workflows/android-apps.yml`) that makes the APK and Play bundle, test-signed until your signing keys are
  added as secrets. iOS: Capacitor 9 shells (`mobile/ios/<app>`) and a build (`ios-apps.yml`) that compiles both for the
  iOS Simulator. `/.well-known/assetlinks.json` answers per host. Publishing steps: `docs/APP_STORES.md`.
- Cash on delivery was decided against (18 December).
- Migration 038. Tests: PHP 296 (PushTest 4, RiderTest 17), site browser 109 incl. the rider journey on the rider host
  with live map and rating. Not tested here: delivery through a real push service, map tiles (both blocked from this
  machine), a phone install of the Android/iOS builds, App Store / Play review.

## v15.0 · IQP Rider: riders collect from sellers and deliver to buyers (18 December 2026)

Design: `docs/superpowers/specs/2026-12-18-iqp-rider-design.md`.

- **Rider app at `/rider/`.** An installable web app (add to home screen) for cheap Android phones, same IQP account.
  Riders apply with their NIN, a photo of their ID and a selfie; staff approve them. An approved rider goes online
  (location is read only while the app is open), sees deliveries near them with the fee, trip distance and items (no
  phone numbers or addresses before accepting), takes one, gets directions and the seller's phone, collects with the
  seller's 4-digit pickup code, then sees the buyer and delivers with the buyer's 6-digit handover code (or leaves a
  photo if the buyer is out). Earnings show in the app and are withdrawn to a bank account in the rider's own name
  through the existing payout flow.
- **Checkout.** "📍 Deliver to where I am now" shows, for each seller, the IQP Rider fee (base + per km on the
  distance estimate) or why a rider is not available. The fee is worked out again on the server, held with the order
  and kept out of the sellers' escrow; the rider earns it only when the buyer's code is entered. Gifts keep seller
  delivery for now.
- **Sellers** set their pickup point in Dashboard → Seller tools, and see the pickup code on the order page once a rider
  has accepted. Buyers see the rider's first name, vehicle and progress on the order page.
- **Admin → Riders** (`/admin/riders.php`): applications with ID photo and selfie, full NIN on request, approve, send
  back with a reason, suspend; delivery rates; recent deliveries. **The rates are starting values (₦800 base, ₦150/km,
  50 km max, ×1.3 road allowance, 3 deliveries at once), not market rates: review them before launch.**
- **Refunds:** the rider fee is not in the sellers' escrow, so refunding a paid order now also refunds unearned rider
  fees for deliveries not yet collected (REFUND ledger entry) and cancels them. If a rider already has the goods, the
  fee is not refunded automatically: staff get a notice to decide.
- The 10-minute cron reopens deliveries not collected within 2 hours, cancels those of cancelled orders and pays
  photo-only drops once the order is delivered.
- **Location was blocked site-wide.** The security header said `geolocation=()`, so no page could read the phone's
  location (this also silently stopped the GPS reading in the seller handover since v13). It is now
  `geolocation=(self)`: only iqpbox.com's own pages may ask.
- Private photos share one helper (`app/Support/PrivatePhoto.php`) for chat photos and rider documents
  (`storage/rider/`, served only to the rider and staff). NINs are encrypted with a key derived from APP_KEY.
- `/login?next=/rider/` (and `/register`) return people to the rider app after signing in; only `/rider/` and
  `/world/` are accepted as destinations.
- Migration 037 (riders, rider_pickup_points, rider_jobs, rider_code_tries, orders.drop_lat/drop_lng, rider rates).
- Tests: tests/php/RiderTest.php (13), tests/e2e/test_rider.py (4, including the full seller → buyer → rider →
  delivery journey in three browsers). All suites: PHP 288, site browser tests 109. The rider app's screens pass the
  axe accessibility checks.
- Not built yet: live rider tracking on a map for buyers, push notifications, several orders in one trip, cash on
  delivery, rider ratings, a Play Store version. Not tested on a real phone or with a real payout.

## v14.9 · Farm World: lifelike men and women, photos in private chat, working 3D checkout (17 December 2026)

- **People look like people.** Your avatar and the passers-by near you are now lifelike men and women with real faces,
  eyes, brows and hair, clothes and proper walking, running, idle and talking movement (CC0 models by Quaternius:
  Universal Base Characters, Modular Character Outfits and the Universal Animation Library, combined by
  `tools/models/build_humans.mjs`). Pick **Man** or **Woman** in the avatar window; skin shade, shirt colour and
  headwear still apply, and hats now sit on the head and move with it. People talk with their hands while their chat
  bubble shows. The Low quality setting keeps the small older figures (it has a 450 KB model budget for slow data).
  The body choice is saved in the existing hat number (4-7 man, 8-11 woman), so nothing in the database changes;
  avatars saved before keep the look they had.
- **Place order in 3D.** Checkout now says what is missing (name, email, delivery address) and puts the cursor there;
  your address and phone are remembered for next time; payment errors are shown; an order that was saved but not
  paid says so and links to My orders.
- **Photos in private chat.** A 📷 button sends a photo from the phone gallery or computer (JPEG, PNG or WebP, up to
  8 MB, at most 6 in 10 minutes). Photos are resized, turned upright and stored outside the web folder
  (`storage/dm/`); only the two people in the chat can open them. Migration 036 adds `world_dm.photo`.
- **Suggested replies fit who you are.** A buyer is offered buyer questions ("Is this available?"), a seller is offered
  seller answers, and they follow the last message ("Can I see a photo?" offers the seller "📷 Send a photo").
  Questions already asked are not offered again.
- **Billboards are clear.** No tree is planted in front of or just behind a billboard.
- **Nothing on top of anything else.** Stall tags (Featured, LIVE, Warehouse) stack neatly above the name board; on
  phones the tap prompt, map credit, place name and mini-map no longer overlap (checked at 360, 390, 1280 and 1366 px,
  with the chat open and closed). An incoming message no longer replaces another open panel.
- **Sign out on a laptop.** The name button in the site header opens a menu with My account, Notifications and
  Sign out (before, Sign out was only in the phone menu). Escape or a click elsewhere closes it.
- Tests: tests/php/DmPhotoTest.php (5), tests/php/AvatarBodyTest.php (2), tests/e2e/test_desktop_signout.py,
  tests/world_v149_ui.py (20 checks); tests/world_assets.py checks the new people. BasketTest now clears its own
  baskets so repeated runs do not hit the 20-basket limit.
- Not checked here: frame rate on real phones. In this container's software rendering the new people cost about 16%
  (0.66 vs 0.79 fps on Medium); fewer of them are drawn up close (Medium 10, High 16, before 14 and 24) to compensate.

## v14.8 · Phone numbers from about 170 countries (17 December 2026)

- The country list in every phone box (sign-up, account, checkout) grew from 77 to 172 countries: the rest of Europe
  (including Poland), the Middle East, Asia, Oceania and the Americas, each with its dialling code and number length.
- Numbers are still read as local to the chosen country first, so existing Nigerian numbers are read exactly as before.
- Tests: PhoneTest gains a worldwide case (Poland, Sweden, Australia, Mexico, the Philippines).

## v14.7 · Read and accept the Terms and Privacy Policy when creating an account (17 December 2026)

- The sign-up form has a tick box: "Click to read and accept our Terms & Conditions and Privacy Policy". It opens the
  full text in a window; **Accept** works only after scrolling to the end ("Scroll to the end to continue."). Ticking
  happens only through Accept. Pressing Create Account without it opens the window.
- The server refuses a sign-up without acceptance of the current version, and stores `terms_version` and
  `terms_accepted_at` on the account (migration 035). Change `Legal::VERSION` and `LEGAL_VERSION` together when the text changes.
- The Terms and Privacy pages and the window show the same text (src/app/31-legal.js).
- Works with the keyboard (the text takes focus; arrows, Page Down and End scroll; Escape closes) and on phones (full screen).
- New tests: tests/php/TermsConsentTest.php (4), tests/e2e/test_terms_consent.py (5).

## v14.6 · Text messages: a provider per country, with one retry (16 December 2026)

- New `.env` lines: `SMS_PROVIDER_<country code>` picks the provider for that country (the longest matching code wins,
  so `SMS_PROVIDER_1` and `SMS_PROVIDER_1514` can differ); `SMS_PROVIDER` covers everyone else. Example:
  `SMS_PROVIDER=twilio` and `SMS_PROVIDER_234=termii`.
- If a provider refuses a text, it is tried once more through another provider that has its settings. Both attempts
  are logged. `SMS_FALLBACK=0` turns the retry off. A bad number is never retried.
- Termii now uses the `dnd` (transactional) route unless `TERMII_CHANNEL` says otherwise: Termii's generic route is
  for promotions and can fail for codes. `.env.example` no longer suggests `generic`.
- Codes are refused with "not set up for this country yet" only when no provider can reach that number.
- Admin → Settings → SMS lists each route with what it is missing, and the log shows which provider sent each text.
- New tests: tests/php/SmsRoutingTest.php (9 tests).

## v14.5 · Dashboard wallet and totals show real numbers (16 December 2026)

- Wallet Balance (overview card and Wallet tab) showed ₦0 for everyone: it read a field the server never sent.
  It now shows the naira wallet that checkout spends ("IQP wallet") and its history (top-ups, refunds, payments).
- `scripts/credit_wallet.php` now records each top-up or debit in the wallet history with its note, not only in the activity log.
- Total Orders and the money card counted only the newest 50 orders, including unpaid and cancelled ones.
  They now come from the server over all orders: buyers see "Total spent" (paid orders), sellers "Paid sales" (their own paid lines).
- New tests: tests/e2e/test_wallet_balance.py (4 tests).

## v14.4 · The gari story now shows an automated factory (14 December 2026)

The 3D story was rebuilt to follow the garri plant animation the owner pointed to
(youtube.com/watch?v=ypfh4RUFqg0, by Henan Doing Mechanical Equipment). The farm and the market stay; in between, one
cut-away factory hall now holds the machine line in the video's order, in ten steps:
harvest, intake belt and drum sieve, paddle washer and roller peeler, grater with mash bagging, fermentation racks
(2 to 3 days, as the video says), hydraulic press, screw conveyor and cake breaker, a row of fryers with stirrers,
cyclone, vibrating sieve and packing machine, then market.

- Product moves on every belt: roots, peeled roots, grits and finished bags. The drum sieve, washer paddles, peeling
  rollers, grater, press, breaker, fryer stirrers and vibrating sieve all move; the fryers steam.
- New poster pictures for phones (20 WebP files). The phone homepage first view is still 297 KB (budget 300 KB).
- The story links both the video and IITA's guide.

## v14.3 · "From cassava to gari" 3D story on the homepage (14 December 2026)

A new interactive story below the homepage hero walks through gari making in a 3D processing village, in nine steps:
harvest, bringing the roots in, peeling and washing, grating, pressing and fermenting, sieving, roasting, cooling and
bagging, and market. The steps follow IITA's *Producing gari from cassava: an illustrated guide for smallholder cassava
processors* (2012), linked under the story; the "five tons of roots for one ton of gari" figure is from CGIAR's RTB programme.

- The scene is built in code (assets/js/gari-story.js) with the three.js copy Farm World already uses; no new libraries.
  Moving parts: the truck, the grater drum, the press, water drips, falling grits, stirring roasters, fire light and smoke.
- Wide screens: the live 3D scene loads once the story is on screen, and the camera glides from station to station.
- Phones and data-saver users: a still picture of each step (10–40 KB) and a "View in 3D (about 1 MB)" button.
  The homepage first view on a phone stays inside the 300 KB budget (297 KB measured).
- Controls: previous/next buttons, arrow keys, Home/End, swipe on phones, and a Pause button. It moves on by itself every
  8 seconds, waits while the pointer or keyboard focus is inside, and does not move by itself for people who ask for reduced motion.
- Without WebGL the pictures and text still work. The animation only runs while the story is visible.
- The last step has "Shop gari" (opens the shop searching for gari) and a link to Farm World.
- New tests: tests/e2e/test_gari_story.py (10 tests).
- Poster pictures can be rendered again with tools/gari-posters/.

## v14.2 · Whole-engine scan (9 December 2026)

Every entry point was checked, read from the code rather than a hand-made list: 50 API files with 209 actions,
52 admin actions, 25 back-office form actions, 13 Farm World admin actions and every admin page. About 30,000 requests
were sent as a visitor, a buyer and a second seller, pointing at another customer's private data, and with hostile input.
The tools are in `tests/security_sweep/` and run with `tests/run_all.sh`, so the same check can be repeated after every change.

**Found and fixed**
- Forms could send people to another website after saving ("redirect" of `//other-site`).
- Staff emails took text people typed as HTML (RFQ titles, names, notes could carry links or hidden content).
- The Farm World trade desk's seller orders and an agent's farmer orders always failed (they asked for a database column that does not exist).
- Adding to the cart or wishlist with an unknown or mistyped product id crashed; a request for quotes without a unit crashed.
- The contact form accepted any text as an email address and crashed on long names.
- 31 API actions crashed when a field was sent as a list, and some on out-of-range numbers; every API now answers 400 with the field's name.
- 7 admin actions and 12 back-office forms (CRM, HR, finance, SOPs, inventory) crashed on missing fields, long text or a record that no longer exists; they now show what to check.
- Anyone could fill the measurement table by inventing session codes; it is now also limited per address.
- When a request fails because of the network or a server error, the site now says so once, instead of failing silently in 40 places.
- The admin two-step sign-in box showed the typed code in white on a near-white background; it is now dark text.
- Ten more colour pairs below the 4.5:1 contrast minimum, found by checking every background/text pair in the code (admin buttons and badges, Telegram and YouTube buttons), and 20 more unlabelled admin fields that only appear when there is data (offers, escrow, quotes, payouts, verifications, prices, agents, partners).
- Pages saved for offline use now also keep `boot.js`, so a page opened before still shows its content without a connection.

**Checked and found sound**: no endpoint showed one customer's orders, messages, payouts, wallet, disputes, AI chats or documents to another; no endpoint let a non-staff user change anything staff-only; payments take amounts from the server, never the browser; webhooks check signatures; password reset links are random, single-use and expire after an hour.

## v14.1 · Website checkup fixes (9 December 2026)

All 17 findings of the December 2026 checkup are fixed, plus four problems found while fixing them.

**Security**
- **Data exports were open to every signed-in user.** `/import-services.php?export_data=orders` (and finance, CRM, staff, inventory) let any buyer download every order with names, emails, phones and addresses. The page is now staff-only.
- Visitors can no longer get unlimited assistant questions by clearing cookies: they are also counted per internet address (only a coded form is kept) and there is a site-wide daily total for visitors (Admin → AI, default 200).
- The marketplace and Farm World no longer allow inline scripts (`'unsafe-inline'` removed from `script-src`); page data now travels in JSON blocks the browser does not run. The admin area keeps inline scripts for now.
- The assistant is told that seller-written text in tool results is data, not instructions. `unique`/`exists` validation rules accept only plain table and column names.

**Fixed features**
- Voice input in the assistant works: the microphone is allowed on our own pages (`Permissions-Policy: microphone=(self)`).
- Track your order works (it asked the API for an action that did not exist) and asks visitors to sign in.
- The shop says "Loading produce…" while loading, and "Could not load produce" with a Try again button when the network fails, instead of "0 verified products".
- The dashboard's recent orders open the right order. Older copies of Contact, Support, Terms, Privacy, AI and Export pages now redirect to the current pages.

**Accessibility**
- Keyboard users can choose a payment method and open message threads (both were clickable boxes a keyboard could not reach).
- The assistant panel takes focus when it opens and gives it back when it closes; on phones Tab stays inside it.
- Readable admin "pending" badges (three were brown on brown); 400+ admin menus and fields are labelled; admin text is at least 13 px; scrolling log tables can be reached by keyboard.
- Header buttons are named by what they show; WhatsApp buttons pass contrast (#075E54); one h1 per page and no skipped heading levels; bigger "Source" and footer links; links in assistant answers are real links (https only).
- Menu and footer say "IQP assistant"; Privacy and Terms describe what the assistant keeps and that it never pays or moves money.

**Tests**: new `tests/e2e` (pytest + Playwright + axe-core, 74 tests: main flows with success, loading, validation and error cases; axe on public, signed-in and every admin page; keyboard focus; 200% zoom; phone widths; the export leak). `tests/run_all.sh` runs them. New PHP tests for the visitor caps and the validator check.

## v14 · Finish, open world, IQP assistant, Africa export (phases 1 to 4 of the v14 build prompt, 9 December 2026)

**Phase 1, finish what was half done**
- Admin → Products → **Price and approve**: a table of pending products with the checked market price beside each; only ticked rows with a price above ₦0 go live, each one audited. The admin dashboard offers "🏷️ Set price" instead of Approve for ₦0 products.
- Migration 034: unpaid orders that older code saved as "processing" become "pending"; new orders default to pending.
- Dashboard: heading with your name and role, quick actions only to real features, "Track →" opens that order, tabs keep their address (`/dashboard#orders`).
- **Farm weather** page (`/weather`): 7-day Open-Meteo forecast for any Farm World city, with farm reminders worked out from the numbers (rain, heat, wind).
- Old placeholder addresses open the real feature: `/farmpass` and `/cropchain` → Bag QR records, `/iqpscore` → IQPScore, `/lend` and `/insurance` → Partner services (when partners are on). Farm store, farm work and community pages are gone.

**Phase 2, Farm World open world**
- Every active market in a city is loaded (up to 100). The first four form the central square; the rest stand on a district grid with roads, gates and signs, and each district market is built only when you come within 75 m and taken down past 150 m, so phones keep under 300 draw calls.
- **Add real markets from OpenStreetMap** (Admin → Farm World): named marketplaces within 15 km of the city are added as "to be confirmed", with a link to their OpenStreetMap entry; nothing already listed is added twice.
- The camera sees through walls and roofs that block your character; you start in front of the most central market gate; a short arrival shot (skipped on any key, with reduced motion, or `?notour`); a dashed route line on the ground and on the minimap to where you are going; regional building styles (south-west, south-east and south-south, East African highland, southern Africa).
- Billboards: only booked ones, plus one free board per market to book. The 2D list has "🚶 Walk there" per market. On phones the Today box moves into the menu.

**Phase 3, the IQP assistant**
- One assistant (`AiAgentService`, `api/agent.php`): the chat button on every page, the AI page, "🤖 Is this a fair price?" on product pages and "🤖 Ask the guide" in the Farm World menu. The system prompt lives only on the server; the old one sent from the browser is gone.
- It looks things up with tools that run on the server with the person's own permissions: live products, checked market prices, the harvest calendar, the weather, export rules, haulage loads (no phone numbers), group buys and auctions, Farm World stalls, and (signed in) the person's own orders with escrow release time. It can search the web (Anthropic web search) and shows the sources it used. It reads crop and pest photos.
- It can only **propose**: add to cart, a price alert, a request for quotes, or a new listing sent for staff review. Each is a card with Confirm and Cancel; nothing happens until the person confirms, a card expires after an hour, and it runs through the same code as the website (RFQs now go through `RfqService` for both). It cannot pay, release escrow, refund or move money.
- In Farm World it marks a stall (beam and dashed line) and walks you there; in the marketplace it links to the stall in Farm World.
- Voice input where the browser supports it (English, Yorùbá, Hausa, Igbo, French); answers in the language you write in.
- Admin → 🤖 AI: model, questions a day for signed-in people and visitors (0 turns visitors off), web search on or off, your prices per million tokens for an estimated cost, daily use, and every action card with its result. Conversations are deleted after 90 days and cards after 180 (daily cron).

**Phase 4, export to Africa**
- Export rules are now kept in the database and edited in Admin → 🗺️ Export rules: ECOWAS, Mali/Burkina Faso/Niger (AES, which left ECOWAS on 29 January 2025), AfCFTA with its e-Tariff link, Ghana, South Africa, Kenya, Egypt, Morocco, EU, USA and the Gulf. Each shows its documents, a note and its official sources. Every rule says **"Not yet checked by IQP staff"** until a staff member ticks "I checked the sources today"; then it shows the date.
- The destination checker groups Africa and the rest of the world. Sellers see, per product, which destinations its uploaded documents are ready for (Dashboard → Export). The assistant answers from the same rules.

**Also fixed**: the order page no longer shows a made-up order with "₦0 held in escrow" when no order is open; it says what to do instead. "⚖️ Open Dispute" only showed a message; it is now **Report a problem** (buyers, paid orders), which opens a real dispute and holds that seller's escrow. Pop-up messages are read out by screen readers.

**Tests**: `AiAgentTest`, `ExportRulesTest`, `MarketImportTest`, `WeatherForecastTest`; browser tests `v14_phase1_ui`, `world_v14_ui`, `v14_agent_export_ui` and `crawl_ui` (clicks every button for guest, buyer and seller, and opens every admin section). The Anthropic API and OpenStreetMap are replaced by fakes in tests.

## v13.1 · Audit fixes (8 December 2026)
- Price alerts are real: set one with "🔔 Price alert" on a product page; Dashboard → Alerts lists and removes them; the 10-minute cron sends one notification when a price falls to the target (`PriceAlertService`). The three sample alerts are gone.
- Notification settings show only real channels (email, text, WhatsApp switch, in-app). The Telegram and weekly-report switches, which saved nothing, are gone.
- Wallet: the Top Up and Withdraw buttons that only showed a message are gone; sellers get "Go to Payouts".
- Seller-only dashboard tabs fall back to the overview for buyers; signed-out visitors are asked to sign in on Notifications.
- Admin: no more missing `slider.js` on every page; the Price Alerts page reads the real columns (it used `direction`/`threshold`, which do not exist).
- Farm World: the sky no longer turns black on Low graphics; the Today box sits top right, off the chat; welcome tips close when you switch city.
- Export: the destination checker adds ECOWAS, AfCFTA, Ghana, South Africa and Kenya with official sources; export documents and RFQs add Ghana, South Africa, Kenya, Egypt, Morocco and other AfCFTA countries.
- Text-message consent wording is 14 px (it was under the site's minimum size).
- Tests: `tests/php/PriceAlertTest.php`, `tests/v14_fixes_ui.py`.

## v13 · Trust, the live market in Farm World, and growth (phases A, B and C of the v13 build prompt)

**Phase A, trust at the handover**
- **Handover code**: the buyer's order page shows a 6-digit code. The seller (or their dispatch rider) types it in with a photo when handing over; a right code marks that seller's part handed over and brings the escrow release forward to 48 hours from then (Admin setting `handover_release_hours`), so the buyer can still report a problem. 5 wrong tries lock it for an hour. Without the code a photo is recorded but changes nothing about the money.
- **Quality grades**: staff write A/B/C grade guides per category (Admin → 🏷️ Quality grades). The seller grades each line with photos; staff or an inspection partner can grade too. The buyer can dispute a grade, which opens a normal problem report. Sellers' grade counts show on their farm page.
- **Repeat baskets**: save a paid order as a basket, put it back in the cart in one tap, or set it to refill the cart every week or two weeks with a notification. It never pays by itself. Buyers can download their spending as CSV.
- **Field agents**: anyone can apply (Dashboard → 🧑🏾‍🌾 Agent); staff approve and set a commission rate. An agent registers farmers who have no smartphone (with their spoken consent and, when SMS is on, a code to the farmer's phone), lists their produce, records handovers and sets up their bank account (the name must match). Admin → Agents shows commission owed; it is not taken from the farmer's money.
- **Seller tools**: low-stock alerts, the checked market price beside your price, and 14-day numbers.
- **Languages**: Pidgin, Yoruba, Hausa and Igbo for the main buttons, marked "draft" until a native speaker ticks them in Admin → Languages.
- **Partner webhooks**: partner requests can also be POSTed to the partner, signed, and partners can answer at `/api/webhooks/partner.php` (docs/PARTNERS.md). USSD gets "My listings".

**Phase B, the live market in Farm World**
- A price board at each Trade Desk (checked prices only, with sources), auction stands and group-buy crates at the seller's stall (bid and pledge from inside the world), a live screen at a live stall (YouTube or Facebook, muted until tapped; a plain link on Data saver or Low graphics), trucks at the motor park for open haulage loads (no phone numbers), one "Today" box, and **shop with a friend**: a link that lets a friend add to a shared list and follow you; each person pays only for their own items.
- Measurement: Farm World records visits, taps and orders against a random 30-day code (no IP address). **Admin → 📈 Farm World results** shows the share of orders that came through Farm World and the go/no-go line for Phase D.

**Phase C, growth**
- **Farm pages**: state and LGA (never the exact address), crops, harvest months, up to 6 photos, recent bag records and grade counts; shown on product pages and as **🌾 Visit the farm** from the Farm World stall.
- **Quality corner** booth beside the Trade Desk when an inspection partner is on.
- **Cooperatives**: start one or ask to join; staff verify it (Admin → 🏛️ Cooperatives) before others can join. Members keep selling and being paid separately; the cooperative gets a combined stock list, an RFQ inbox and a sign over its stall in Farm World.
- **Gifts from abroad**: in the cart, "Send as a gift to someone in Nigeria" takes the recipient's name, phone and address. On the order page the giver can pay by card in US dollars, pounds, euros or Canadian dollars through Flutterwave at the dated rate in Admin → Currencies plus `GIFT_FX_MARGIN` (default 3%), shown before paying. Once paid, the recipient gets the handover code by SMS.
- **Harvest calendar** (Admin → 🗓️ Harvest calendar): every entry needs a linked source; seeded with FAO GIEWS crop-calendar entries for Nigeria. The shop shows "In season now", product pages say when a product is in season, and stall lists put in-season produce first.
- **Export documents** (Dashboard → 🚢 Export): sellers upload phytosanitary certificates, certificates of origin and other papers per product and destination (EU, UK, US, Canada, UAE, ECOWAS). Files are private. A product shows **Export-ready** for a destination only when staff have approved an in-date phytosanitary certificate and certificate of origin for it. RFQs can now be in naira or dollars, with a trade term (FOB, EXW, CIF, FCA) and destination.

**Not built: Phase D** (voice ordering, AI guide in the world, headset mode, warehouse receipts). The v13 prompt says to build it only if, after 60 days live, Farm World brings at least 10% of orders out of at least 20. Admin → Farm World results shows that number.

- Database migrations 031 to 033 (`php scripts/install_db.php`).
- Tests: `tests/php/WorldEventTest.php`, `HandoverTest.php`, `QualityTest.php`, `BasketTest.php`, `AgentTest.php`, `SellerToolsTest.php`, `PartnerCallbackTest.php`, `WorldLiveTest.php`, `SharedCartTest.php`, `GrowthTest.php`, `GiftPayTest.php`; browser checks `tests/v13a_ui.py`, `tests/worldv13_ui.py`, `tests/v13c_ui.py`.

## v12 · "Later" phase: crypto, auctions, live selling, haulage, partners, USSD, installable app, partner API

- **USDT / USDC through ForgeLayer** (on when `FORGELAYER_API_KEY` and `FORGELAYER_WEBHOOK_SECRET` are set). The buyer picks a token and network on the order page and gets a deposit address of its own, the exact amount, a QR code and a 15-minute countdown. The price is the order's naira total at the dated dollar rate in Admin → Currencies plus 1%. Only a signed, fresh `deposit_confirmed` message from ForgeLayer marks the order paid, and only for the right token and at least the amount; part payments wait for a top-up. A wrong token, an extra payment or a payment more than an hour after the quote expired is never accepted automatically: it waits for staff in **Admin → 🪙 Crypto payments** (Accept or Returned). Get legal advice first: the CBN rules on crypto from Nigerian customers apply.
- **Auctions**: a seller auctions a lot (Dashboard → 🔨 Auctions & live) with a start price per unit, a minimum raise and an end time (10 minutes to 7 days). Buyers bid per unit on the product page; nothing is charged while bidding. A bid in the last 2 minutes adds 2 minutes. When it ends, the top bidder gets a normal unpaid order for the lot, paid into escrow like any order. A seller can cancel only before the first bid.
- **Live selling at Farm World stalls**: a stall owner goes live for up to 3 hours with a note, a product and a link to a live video on YouTube, Facebook, Instagram or TikTok (IQP never hosts video). Farm World shows a "Live now" box in that city with live stalls and running auctions.
- **Haulage board** (`/haulage`): anyone signed in posts a load (from, to, cargo, weight, pickup date, budget); others quote a price and vehicle; the poster accepts one. Only then do the two see each other's phone numbers. The page says plainly that IQP only connects them and that escrow does not cover haulage.
- **Partner services**, each OFF until a partner is named in `.env`: pay later (buyer, unpaid orders of ₦20,000 or more), cash advance (seller, up to half of the escrow released to them in the last 90 days), storage and quality inspection. Each request needs the user's tick to share their details, is emailed to the partner, and staff record the answer in **Admin → 🤝 Partners**; the user sees it in Dashboard → Partner services.
- **NIN checks through Dojah** (on when `DOJAH_APP_ID` and `DOJAH_SECRET_KEY` are set): the name on the NIN is compared with the account name. Only the last 4 digits and the result are kept, 3 tries a day. A match is shown to staff; it does not give the verified badge by itself.
- **USSD menu** for feature phones through Africa's Talking (`api/ussd.php`, on with `USSD_ENABLED=1` and `USSD_CALLBACK_TOKEN`): market prices, and the latest orders of the account whose confirmed phone number is calling. Nothing can be bought or changed by USSD.
- **Installable app and offline page**: `site.webmanifest`, `sw.js`, `offline.html` and app icons. Phones can install IQP Farms from the browser. With no connection a clear offline page shows; pages opened before still open. API answers, admin pages, payments and Farm World are never stored on the phone.
- **Android app**: `docs/PHONE_APP.md` explains building the Play Store app with Bubblewrap; `/.well-known/assetlinks.json` is filled from `ANDROID_PACKAGE` and `ANDROID_CERT_SHA256`.
- **Partner API** (`/api/v1/partner.php`): read-only live listings and checked prices for partners, with keys made in Admin → Partners (shown once, stored as a hash, revocable, 600 requests an hour). No buyer, seller contact or order data.
- Go-live checklist: new lines for crypto, partner services, USSD and the Android app link.
- Database migrations 028 to 030 (`php scripts/install_db.php`).
- Tests: `tests/php/ForgeLayerTest.php`, `AuctionTest.php`, `LiveStallTest.php`, `HaulageTest.php`, `PartnerTest.php`, `UssdTest.php`, `PartnerApiTest.php`; browser checks `tests/crypto_ui.py`, `auctions_ui.py`, `haulage_ui.py`, `partners_ui.py`, `partner_api_ui.py`, `pwa_ui.py`.

## v12 · "Next" phase: real prices, seller payouts, currencies, WhatsApp, bag QR codes, market days, group buying

- **Researched Nigerian market prices for all 123 products** (`database/prices/ng-2026-12.json`, applied with `php scripts/apply_prices.php`). Each price has its source, how it was worked out and the date: 17 quoted from a source, 27 worked out from a quoted price, 12 from live listings, 67 estimates. Estimates never appear on `/prices` and a product with an estimated price stays pending until staff check it. Every change is kept in `price_records`.
- **`/prices`**: a public page of checked market prices with sources, linked from the footer and in the sitemap. Product pages show the market price next to the shop price. Staff record a price check (and can apply it) in **Admin → Market prices**.
- **Seller payouts** (Dashboard → 💸 Payouts): the seller saves a bank account, which Paystack confirms by name; requests a payout from the escrow released to them. Staff pay by hand and mark it Paid, or with `PAYOUTS_AUTO=1` `cron/payouts.php` sends it by Paystack Transfers and the transfer webhook records the result.
- **Currencies**: "Show prices also in" (footer) adds an approximate price in dollars, pounds, euros and others beside naira. Rates are dated and set in **Admin → 💱 Currencies**. With `MOBILE_MONEY=1` and Flutterwave set up, buyers in Ghana, Kenya, Uganda, Rwanda, Tanzania, Zambia and CFA countries can pay by mobile money in their own currency at the rate plus `MOMO_FX_MARGIN` (default 3%).
- **WhatsApp order updates** for users who switch them on (Dashboard → Account), through an approved Cloud API template. Off until `WHATSAPP_TOKEN` and `WHATSAPP_PHONE_ID` are set.
- **Bag QR codes** (Dashboard → 🏷️ Bag QR codes): printable labels; scanning opens `/bag/CODE` with the product, farm, packing date and the seller's updates. A code can be withdrawn.
- **Market days** (Admin → 📅 Market days): staff schedule a day at a Farm World market, stall owners join with an offer, and Farm World shows a banner that walks visitors there.
- **Group buying** (Dashboard → 👥 Group buys): a lower price if buyers together pledge enough by a deadline. If they do, each gets a normal order to pay through escrow; if not, nobody is charged.
- The database clock now matches PHP's, so times shown and times checked agree.
- Database migrations 026 and 027.
- Tests: `PriceRecordTest`, `PayoutTest`, `CurrencyTest`, `WhatsAppTest`, `BagCodeTest`, `MarketDayTest`, `GroupBuyTest`, and browser checks for each.

## v12 · "Now" phase: listing edits, reviews, go-live checklist, Farm World speed, health watch

- **Sellers edit their own listings** (Dashboard → My listings → Edit). Price, stock, minimum order and unit change at once. Name, description, category, origin and photo changes on a live listing wait for staff approval (Admin → Products → "Changes waiting"), and the old version stays on sale until then. The seller is told when changes are approved or rejected.
- **Pending products need a price before they go live**: Admin → Products → Pending has a ₦ box and an Approve button on each row; a product at ₦0 can no longer be made active.
- **Reviews from real buyers only**: a buyer can review each item once its order is delivered and paid, with 1 to 5 stars, a comment and an optional photo. Reviews show "verified purchase" and the buyer's first name only. Sellers can reply once (Dashboard → 💬 Reviews). Staff can hide a review with a reason (Admin → Reviews); hidden reviews stop counting towards the rating and the IQP score.
- **Admin → 🚦 Go-live checklist**: checks security settings, the database, payment keys (live or test, never shown), webhooks, SMS, email, scheduled jobs, backups, upload folder and the catalogue, and says how to fix each one. Every scheduled job now records when it last ran.
- **Admin → 📱 Farm World speed**: each visit sends one anonymous report (device kind, system, browser, graphics chip, frames per second) about a minute in, so you can see how real phones run Farm World. No names, accounts or IP addresses are kept; at most 3 reports an hour per visitor.
- **Health watch** (`cron/health.php`, every 10 minutes): website answering, payments failing to start, bad payment-notice signatures, paid payments not updating their order, error spikes, stale backups and stopped scheduled jobs. The admin gets one email (and a text if SMS is set up) when a check starts failing and one when it is fixed. If the database itself is down, one email an hour.
- **Backups you can trust**: `scripts/restore_test.sh` loads the newest backup into a throw-away database, counts the key tables, unpacks the files and cleans up, without touching the live site.
- **Automatic tests on GitHub**: every push builds a fresh database from the migrations (twice, to prove they re-run safely), runs all PHP tests, checks every PHP and Farm World file parses, and builds the web app.
- **Settings file fix**: a comment after a value in `.env` (as in `.env.example`: `APP_ENV=production   # production | local`) was read as part of the value, so such a line gave APP_ENV "production   # production | local", and `FLW_SECRET_HASH=   # …` gave Flutterwave's webhook check the comment as its secret. A `#` after a space now starts a comment; a `#` inside a value (`ab#cd`) and anything in quotes are kept.
- Database migration 025 (`php scripts/install_db.php`).
- Tests: `tests/php/ListingEditTest.php`, `ReviewTest.php`, `GoLiveTest.php`, `WorldPerfTest.php`, `HealthTest.php`; browser checks `tests/listing_edit_ui.py`, `tests/reviews_ui.py`, `tests/golive_perf_ui.py`; full local suite `tests/run_all.sh`.

## v11.3 · Phones in every country, phone confirmation and sign-in codes

- Phone numbers are read with the user's country (all 54 African countries plus the UK, US, EU, Gulf, China, India and other trading partners) and saved in international form (+254712345678). Before, only Nigerian local numbers could be texted. Unclear numbers are refused rather than guessed.
- Registration asks for country and mobile number. When SMS is set up, a 6-digit code is texted to confirm it; buying and listing products wait until the number is confirmed. Without SMS settings nothing is blocked.
- Sign-in codes: each user can switch on a texted code at sign-in (Dashboard → 📱 Account). Sellers get it on when they confirm their number. "Email me a code instead" is always offered, and if a text fails the code is emailed, so nobody is locked out. Farm World's sign-in box asks for the code too.
- Codes: only an HMAC is stored, 10 minutes, 5 tries, a new code replaces the old one; at most 3 codes per account per 15 minutes, 5 per number per hour, 10 per visitor per hour.
- Texts go to the account's confirmed number; numbers typed at checkout are read with the account's country.
- Security: the sign-in, registration, password reset and contact API now needs the page's security token (stops another site signing a visitor in to an account it controls). Pages left open past their session fetch a fresh token and retry once.
- `config/database.php` no longer has fallback database values; the database name, user and password come only from `.env`.
- Database migration 024 (`php scripts/install_db.php`).
- Tests: `tests/php/PhoneTest.php`, `tests/phone_flow.py`, `tests/phone_ui.py`.

## v11.2 · SMS through Twilio

- SMS works with Twilio (also Termii, Africa's Talking, Vonage). Numbers typed as 0803 123 4567 are sent as +2348031234567; before, every text to a Nigerian number would have failed.
- Termii requests follow its current API (key and channel in the body). Every provider gives up after 10 seconds, so a slow SMS service cannot hold up checkout.
- Sellers get a text when their part of an order is paid (if their account has a phone number). Texts say NGN instead of ₦, so each fits in one SMS.
- Admin → Settings → SMS: shows whether SMS is set up and which .env settings are missing (never their values), a "Send test SMS" button, and the last 12 texts with the provider's reason for any failure.
- .env: a later line with a value now fills an earlier empty line for the same name (copying .env.example left "APP_KEY=" above the real key, so the key was ignored).
- Tests: `tests/php/SmsTest.php`, `tests/php/EnvTest.php`, `tests/sms_admin.py`.

## v11.1 · Security audit and the original logo

Full report: `docs/SECURITY_AUDIT_2026-12.md` (what was wrong, how it was fixed, how it is tested, and what to do on the server).

### Fixed
- Signed-in POSTs to the shop, AI and payment APIs need the session's CSRF token (form field or `X-CSRF-Token` header). Pages carry it in a `csrf-token` meta tag.
- Sellers see only their own lines of an order shared with other sellers, and their own part's total (order list and order page).
- An admin can no longer create staff accounts through the CSV import; imported accounts get only customer roles and an unguessable password.
- Password-reset tokens are stored as SHA-256 hashes, and the database clock alone sets and checks their expiry (it was off by the PHP/MySQL time-zone gap).
- Sign-in takes the same time for unknown emails and upgrades older password hashes to bcrypt cost 12.
- Database error text no longer reaches visitors from the shop, auth and AI APIs.
- Contact form: 5 messages an hour per visitor, 3 per sender. Line breaks are stripped from email subjects and addresses.
- `src/`, `tools/`, `admin/sections/` and `admin/partials/` cannot be downloaded or requested.
- Headers: `X-XSS-Protection: 0`, HSTS behind Cloudflare, no `X-Powered-By`; the CSP no longer lists cdnjs or api.anthropic.com.
- Admin "View" on a product opens that product (it opened the shop).

### Dependencies
- Realtime server: `ws` 8.18.0 → 8.23.1 (high-severity advisories). Build: `esbuild` 0.24.2 → 0.25.12.
- Chart.js 4.4.1 is served from `assets/vendor/` instead of a CDN.

### Logo
- Back to the original IQP Farms shield (`logo.png`), served as 80 and 160 px WebP. The SVG redraw and its favicon are removed; the touch icon is 7 KB (was 42 KB).

### Removed
- Unused pages `pages/faq.php`, `marketplace.php`, `products.php`, `categories.php`, `blog.php` (their old addresses still redirect) and three one-off scripts in `tools/`.

### Tests
- New: `tests/security_exposure.py`, `tests/security_access.py`, `tests/php/AuthSecurityTest.php`.

## v11 · Real street maps and search fixes

### Sellers list their own products
- Dashboard → 🌾 My products: a seller fills in name, category, price per unit, unit, minimum order, stock, origin, description and a photo. The listing is saved as pending and appears for staff in Admin (the pending products list on the dashboard, and Products), where staff set it active. The seller sees each listing's status. New: `api/seller_products.php`, `app/Services/SellerProductService.php`.
- The status, owner and listing type are set by the server, never by the form. At most 30 listings per seller can wait for review, and 20 can be sent an hour.
- Farm World's "Open stall" panel links to the form when the seller has no live product yet.

### Farm World on phones
- The interaction prompt ("F · Claim or inspect stall", "F · View ad") is now a button. On a phone it reads "👆 Tap here · …" and a tap does what F does, so sellers can claim a stall or book a billboard without a keyboard. The 👆 Interact button still works too.

### Search (from the December 2026 SEO audit)
- Category pages: `/shop/<category>` for each category that has something on sale, with the listings in the HTML, a breadcrumb and its own title. Empty categories answer with noindex and stay out of the sitemap. Products are matched by category id, so "Fruits" no longer pulls in "Vegetables & Fruits".
- `/faq` replaces `/faq.php` (301): ten questions answered from the terms, the escrow and price guides and the contact details, with FAQPage data. The footer links to it.
- Real text in the HTML of /journey, /export, /contact, /terms, /privacy and /ai, each with its own description. Before, they printed a heading and "Loading…".
- Shorter titles that fit in search results (home, shop, products with their unit), breadcrumbs on products and blog posts, the seller as the product brand, and an Organization record with the Ibadan address, phone and social profiles.
- Sitemap: /faq and the category pages added, /world/ dropped (it now points to /farm-world as its main page), and every URL carries a date.
- Wrong or placeholder facts replaced: the placeholder "RC No. 1234567" on the terms page is now the real CAC number, RC 7644514 (also in the Organization data), "Phytosanitary Certificate (NAFDAC)" (NAQS issues it), "FDA prior notice 2–5 days before arrival" (for sea freight it is at least 8 hours) and "EUDR from Dec 2024".
- New test: `tests/seo_v11.py`.

Every one of the 102 Farm World towns now has real streets and building outlines from OpenStreetMap: 38 in Nigeria (33 state capitals, Abuja, Lagos, Onitsha, Aba and Potiskum; Umuahia, Ikeja and Damaturu are not Farm World towns yet) and 64 across the rest of Africa. Each map covers up to 1.3 km around its centre, which is as far as a visitor can go, and shows "Streets © OpenStreetMap contributors". A town added later without a map still gets the generated layout.

37 markets were found on OpenStreetMap under the same name within 6 km of the town, so they now sit at their real position and no longer say "name to be confirmed". Six of them had placeholder names such as "Lilongwe Main Market" and now carry the real name (Lilongwe Central Market). Three matches were rejected by hand: Windhoek (a wood market), Bujumbura (the old central market, which no longer runs) and Akure (too weak a match). Where no market matched, the map is centred on the city centre and the names keep their "to be confirmed" note. Migration 023 sets the 37 markets on existing sites; `seed_world.php` sets them on new installs.

Fixed in `fetch_osm.py`: names are compared without words like "Market", "Main" or "Central". Before, "Bodija Market" matched "Oja Oba Market" because both end in "Market". Building outlines with fewer than four points are skipped instead of being drawn as parks. The script also names a second public server to try if the main one refuses you.

## v10 · Stage 3 (Farm World v4 and the Trade Desk)
People in Farm World are now animated 3D characters (Quaternius, CC0). Each visitor keeps their chosen skin and outfit colours. Extras near you use the same characters without name tags, and one extra leaves the street for each real visitor who arrives. Farther away they stay simple, so phones keep up.

You can drive. Walk up to a parked car, danfo, keke or okada in a motor park and press E (or the Drive button on a phone). Streets allow 40 km/h and the area around markets 15 km/h. Market cores are walk-only. The vehicle stops at walls and for anyone in front of it, and traffic slows down for you. Other visitors see your vehicle. There are still no missions, points, damage, fuel, police or races.

The towns look better on Medium and High. Light comes from a small CC0 light map that changes with the time of day, roads turn wet and reflective when it is really raining in that city, and there are CC0 street lights, trees and bushes that move in the wind. Press P for photo mode: it hides the interface, lets you pick the time of day and saves or shares the picture.

Big OpenStreetMap tiles (up to 2 km around the market) are streamed in 200 m pieces at three levels of detail, and a big tile opens the town up to 1.2 km for walking and driving. `scripts/world/fetch_osm.py` now defaults to 2 km and has `--priority` for the 37 state capitals and the 10 largest African cities. No tiles ship in this zip, because OpenStreetMap could not be reached from the build machine; run the script once from any computer.

Sound now includes traffic, generator hum near markets and an engine note while you drive, with a volume slider. Sound on/off and volume are remembered, nothing plays before your first tap, and Data saver keeps it off.

The Trade Desk brings bulk buying into the world. Every market forecourt has one. It shows real open requests (this town first), lets buyers post a request and compare quotes, and lets sellers quote on requests that match their products. Accepting a quote creates an order at the quoted price, paid into escrow. The seller marks it dispatched with a waybill number or photo; the buyer then confirms delivery (the seller is paid) or reports a problem (a dispute opens and the escrow is held, so the 7-day auto-release skips it). Wholesalers' stalls get a warehouse marker with directions.

Fixed along the way: sellers could never send a quote (the sample-photo variable was never set), accepting a quote always failed (it wrote to database columns that do not exist), the security policy blocked the realtime WebSocket so Farm World always fell back to polling, and the admin Business page crashed when the operations tables existed.

Migrations 021 (vehicle and speed in presence) and 022 (requests remember their town). New tests: `world_assets`, `world_models`, `world_drive`, `world_look`, `world_stream`, `world_sound`, `world_trade`, `world_budget`, `trade_e2e`.

## v10 · Stage 2 (front end)
The shop has real page addresses: `/shop`, `/product/<name>`, `/b2b`, `/rfq/<id>`, `/blog/<post>`, `/orders/<ref>` and `/farm-world`. Each page gets its own title, description, canonical link and Open Graph tags, with the page content in the HTML before any JavaScript runs, so search engines and link previews can read it. Old `?tab=` links and old `.php` addresses redirect to the new ones. The sitemap lists products, blog posts and open requests.

The whole site uses one design: white paper, green and pepper red, a plantain-yellow sign for the home page, and the Archivo typeface, which is now hosted with the site instead of loaded from Google. The header is one row on phones, with a bottom bar for Home, Shop, Farm World, Orders and Account, and one help button replaces three floating ones. The home page fits in about five phone screens.

The app is built from `src/app/` into one hashed file with esbuild, and React is hosted with the site. The home page went from 835 KB to 245 KB on a phone, mostly by replacing the 370 KB logo picture with a small vector mark. Product photos get WebP copies at 400, 800 and 1200 px (`php scripts/images/convert_products.php` once, then automatically on upload).

Guests can fill a cart without signing in; signing in moves it into their account. First visits no longer produce 401 errors, and market prices are fetched once per page. If the page breaks, a plain "Something went wrong" screen with a Reload button appears and the error is logged to `logs/client_errors.log`.

Every form field has a label, every page has one main heading, buttons are at least 44 px and text at least 14 px. Admin uses the same design, fits a phone, has empty states instead of blank charts, and has a new Blog section for writing posts. `admin/index.php` is split into `admin/sections/`.

Removed because they were not true: five blog posts with made-up market figures, a newsletter promising Monday emails, freight "partners" with $0.00 rates, a "Verified Buyer" label, a template download button that downloaded nothing, a "wallet top-up next month" promise and an "AI Online" badge.

Migration 020 (blog posts). New tests: `seo_urls`, `guest_errors`, `page_weight`, `a11y_scan`, `admin_look`.

## v10 · Stage 1 (security, money, real data)
- **Security:** removed `api/claude.php` (it let anyone use the Anthropic key); AI advisor needs sign-in (20 questions/hour) with a fixed system prompt. Rate limits are stored in the database (they no longer reset when a client drops cookies): 5 failed sign-ins per email and 20 per IP per 15 minutes. Real visitor IP behind Cloudflare (`ClientIp`, trusted ranges in `config/cloudflare_ips.php`). Admin hierarchy: only superadmin manages admins; the last superadmin cannot be demoted. Suspensions and role changes apply on the next click. Same message for every failed admin sign-in. Two-step sign-in for admins (authenticator app, 10 backup codes, email code; needs `APP_KEY`). Sign-out is POST only. Superadmin can open CRM.
- **Money:** one escrow per seller per order (shipping shared by subtotal, adds up exactly); escrow is created once inside the payment transaction and never reset; milestones release once and each release is a ledger entry; buyer "Confirm delivery" releases each seller's own share once (it used to pay the whole order to the first seller, again on every press). Allowed status changes only, for orders, payments, payouts, escrow, milestones and disputes; admin money actions run in one transaction and are audited. Manual mark-paid: superadmin, reason and reference. New orders start pending; unpaid orders expire after 24 h and give their stock back; cancelled/refunded orders give stock back once; money for an expired order is not marked paid and the admin is told to refund. Escrow auto-releases 7 days after shipping unless disputed.
- **Real data:** homepage numbers counted from the database (hidden below 10, with an invitation instead); removed invented stats, testimonials, "Verified Seller" and default 4.5 ratings, crypto payments and unbuilt features (kept behind `features_enabled`); NAFDAC badge only after an admin checks the number; market prices show source and date and grey out after 7 days. Terms and privacy text updated to match (please have them reviewed).
- Migrations 016–019; tests `tests/php/` (62 unit checks), `admin_e2e.py`, `real_content.py`, `world_counts.py`, plus additions to `smoke.py` and `payments_e2e.py`.

## Farm World v3 · Phases 2–5 (payments, paid ads, real places, realtime, chat, extras)
- **Payments:** Paystack and Flutterwave hosted pages (redirect flow), `payment_intents` settled exactly once by return page, signed webhook (`api/webhooks/*`) or reconciliation cron; re-verified with the gateway before value; unapplied payments credited to wallet. Pay now on the marketplace order page and checkout.
- **Wallet:** top-ups and refunds (`wallet_transactions`, idempotent per reference).
- **Paid ads:** admin rate card (provisional prices flagged), VAT, 30-min holds, billboard review with automatic refund on rejection, featured stalls, sponsored search (labelled), receipts, orders-after-click attribution.
- **In-world shopping:** cart drawer, one-page checkout, My orders, make an offer (RFQ + private message), QR stall cards, price compare in search.
- **Real places:** all 36 Nigerian states + FCT and every African country's capital and main trading city (102 cities, about 120 markets, 897 regions from Natural Earth); market names flagged unverified until an admin confirms; Africa map v2 (zoom, states, search, no label overlap, nearest market); OpenStreetMap street tiles (`scripts/world/fetch_osm.py`, `import_osm.php`) rendered around the market core with attribution; regional building styles.
- **Realtime:** optional WebSocket server (`realtime/`) with signed tickets, interest management, publish endpoint, automatic polling fallback; 1,000-client load test p95 95 ms.
- **Chat:** fades 60 s after the last message, deleted after 15 quiet minutes; private messages with quick replies and typing; spam control (repeats, links only from sellers, word list), report, block, admin mute; reported copies kept 7 days.
- **Extras:** live seller marker, real weather (Open-Meteo), data saver, simple 2D list mode, 7 interface languages, first-visit tour, seller insights.
- Migrations 013–015; crons `reconcile_payments.php`, `world_cleanup.php`; tests `payments_e2e.py`, `world_overlap.py`.

## Farm World v3 · Phase 1 (look, city, interface)
- three.js r187 bundle with post-processing; Low/Medium/High quality tiers with automatic choice and step-down.
- Street district: roads with roundabout, kerbs and gutters, storey buildings with zinc roofs and water tanks, power lines, motor parks, laterite market floors, market clutter.
- Ambient traffic (danfo, keke, okada, cars, lorries) and decorative shoppers, never counted as visitors.
- New HUD: slim top bar, menu, fading arrival card, chat drawer with emotes, rotating radar minimap, hide-interface key (H), controls help.
- Redesigned stall panel; readable empty billboards moved to the roadside.
- Static batching and shared materials (about 6x fewer draw calls).
- Fix: stationary visitors vanished from others' view after 15 s (presence timestamp now always refreshed).
- Tests: `tests/world_overlap.py` (no overlapping HUD controls at 360–1920 px).

## Farm World v2
- New engine (`world/js/*`), self-hosted three.js, real solar day/night, Africa map, product search with auto-walk, live sales feed, emotes, mobile HUD.
- Seller shops (theme, tagline, featured product, banner) and billboard ads (4 per market) with honest view/click counters.
- Admin moderation page `admin/world.php`; migration `012_world_v2.sql`; uploads in `uploads/world/`.
- Removed old `world/world.js`.

## v6 (restructure + cleanup)
**Restore point:** the v6 zip you uploaded is identical to v5; keep it if you need anything removed below.

**Structure**
- Public pages moved to `pages/` (URLs unchanged via `.htaccess` rewrites); cron moved to `cron/daily.php`.
- Protected folders (`app config database logs partials routes scripts storage tests cron docs`) each have a deny `.htaccess`.
- New `.user.ini` for PHP-FPM hosts; `.htaccess` php_value lines are guarded by `IfModule`.
- PHP errors log to `logs/php_error.log` when no `error_log` is configured.

**Removed**
- Market-intelligence subsystem (`api/ai_market.php`, migration 004, duplicate `market_prices` definition).
- Dead `api/iqpscore.php` call and unused state in `index.html`.
- Mock product list (`PRODUCTS_FALLBACK`), fake `MARKET` ticker, NOWPayments/Coinbase gateway entries (not supported server-side).
- "NAFDAC approved" claims on sample marketing posts.

**Fixed**
- `/contact.php` and other pages: broken partial includes.
- Uploads `.htaccess` invalid regex (would 500 every image on Apache); legacy `Order allow,deny` blocks.
- Duplicate security headers; sitemap XML validity; `ai_helpers.php` fatal; `admin/documents.php` undefined variable; `errors/500.php` undefined variables.
- Wrong-method API calls return 405 with an `Allow` header instead of 404.
- CSRF now enforced on `api/orders.php`, `messages.php`, `notifications.php`, `rfq.php` (SPA sends the token).
- `favicon.png` 2.3 MB → 46 KB, `logo.png` 2.9 MB → 370 KB.

- Dashboard crash (`iqp is not defined`) fixed: the IQPScore tab now reads the real score state. The whole SPA script now passes an undefined-variable lint, and the dashboard opens for new buyer, farmer and seller accounts with every tab clickable.

**Verified:** fresh install (67 tables, no warnings), 107-request crawl on real Apache with guest/buyer/admin sessions, protected folders 403, uploads served, Farm World end-to-end.
**Not verified:** live Paystack/Flutterwave/SMS/Telegram/Claude; real GPU, mobile, Safari for the 3D world; LiteSpeed; MySQL 8.
