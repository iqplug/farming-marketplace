# IQP Rider — design (v15.0)

## Why
Buyers on IQP today depend on each seller to arrange delivery, and many farms are far from buyers. IQP Rider lets
approved riders pick up goods from a seller's store or farm and deliver them to the buyer, the way Glovo riders do,
with the money held in escrow until the buyer's handover code is entered at the door.

## Decided by the owner (18 Dec 2026)
1. **Fee:** base fee + fee per km, rates set by admin. The buyer drops a pin (phone location) at checkout.
2. **Who pays:** the buyer, at checkout, as part of the order. It is held with the order and becomes the rider's
   earnings when the buyer's 6-digit handover code is entered at delivery.
3. **Vetting:** NIN + photo of ID + selfie, checked by staff before a rider can take jobs.
4. **App:** a separate installable web app (PWA) at `/rider`, same IQP account, built for cheap Android phones.

## Calls made by Claude (owner can change)
- **Distance** is the straight line between the seller's pickup pin and the buyer's pin × a road factor (admin setting,
  default 1.3), rounded up to 0.1 km. No paid maps API; the app says it is an estimate.
- **Default rates** are placeholders an admin must review: base ₦800, ₦150/km, max 50 km, max 3 active jobs per rider.
  Admin → Riders shows and edits them. Nothing is presented to buyers as a market rate.
- **One delivery job per seller per order.** A multi-seller order has one rider job per seller that chose IQP Rider.
- **Choice per seller at checkout:** "IQP Rider (₦fee, about N km)" is offered only when that seller has set a pickup
  point, the buyer gave a location and the distance is within the max. Otherwise "Seller arranges delivery" (as today).
- **The fee is computed on the server** at order creation (the page's quote is never trusted) and stored per job.
  `orders.shipping_cost` = sum of rider fees. Escrow's seller split excludes rider fees (so sellers never receive them).
- **Rider earnings** go to the same payout balance and bank-payout flow sellers use (PayoutService), not to the shopping
  wallet, so a rider can withdraw to a bank account in their own name. There is no bank withdrawal from the shopping wallet.
- **Job flow:** open (order paid, no rider) → accepted (a rider took it; one atomic claim) → picked up (rider enters the
  seller's 4-digit pickup code; this marks that seller's part dispatched and starts escrow as today) → delivered (rider
  enters the buyer's 6-digit handover code with a photo and the phone's location, through the existing HandoverService)
  → rider paid. If the buyer is absent the rider can leave a photo; the fee is then paid when the order becomes delivered
  (buyer confirms) — staff can also settle it.
- **Release / timeouts:** a rider can give back a job before pickup; an accepted job not picked up within 2 hours goes
  back to open (cron). Cancelling a paid order before pickup cancels its jobs (the refund already covers the order total).
  After pickup, problems go to staff (dispute), never automatic.
- **Privacy:** a rider sees the pickup area and drop area (no phone numbers or exact address) before accepting; the
  seller's phone and pickup address after accepting; the buyer's name, phone and address only after pickup. NIN is
  encrypted with a key derived from APP_KEY (as 2FA secrets are); only the last 4 digits are shown, to staff. ID photo and
  selfie live in `storage/rider/` and are served only to staff and the rider.
- **Buyer and seller view:** the order page shows the rider's first name, vehicle and job status; the seller's order
  view shows the pickup code to give the rider at handover.
- **Rider app:** apply → waiting for approval → go online (shares location while open) → nearby open jobs sorted by
  distance to pickup with fee → active job with "Directions" links (Google Maps with coordinates), call buttons, pickup
  code entry, delivery code + photo → earnings and payout. Polls every 20 s while open; no background tracking.

## Not in v15.0
Live rider tracking on a map for buyers, push notifications, batching several orders in one trip, cash on delivery,
rider ratings, Play Store packaging.

## Data
- `riders` (user_id PK, status applied|approved|rejected|suspended, nin_enc, nin_last4, id_photo, selfie, vehicle,
  plate, state, lga, online, lat, lng, loc_at, reject_reason, reviewed_by, reviewed_at, created_at)
- `rider_pickup_points` (seller_id PK, lat, lng, address, updated_at)
- `rider_jobs` (id, order_id, seller_id, rider_id, status open|accepted|picked_up|delivered|dropped|cancelled,
  pickup_lat/lng, drop_lat/lng, km, fee, accepted_at, picked_up_at, delivered_at, earned_at, cancelled_at, created_at;
  UNIQUE order_id+seller_id)
- `orders.drop_lat`, `orders.drop_lng`; app_settings rider_base_fee, rider_per_km, rider_max_km, rider_road_factor,
  rider_max_active.
