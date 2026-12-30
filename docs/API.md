# IQPBOX API Reference (v1.0)

Base URLs:

- Legacy (default): `/api/{endpoint}.php`
- Versioned: `/api/v1/{endpoint}.php`

## Headers

| Header | Required | Description |
|--------|----------|-------------|
| `Content-Type` | POST | `application/x-www-form-urlencoded` or `multipart/form-data` |
| `X-API-Version` | No | API version (default `1.0`) |
| `X-API-Key` | No | Optional machine-to-machine key (see `api_keys` table) |
| `Cookie` | Session endpoints | PHP session cookie for browser clients |

## Response envelope

### Success (HTTP 2xx)

```json
{
  "success": true,
  "user": { },
  "meta": {
    "api_version": "1.0",
    "request_id": "a1b2c3d4e5f6g7h8",
    "route": "api.auth",
    "duration_ms": 42
  }
}
```

Payload keys remain at the top level for backward compatibility with the SPA.

### Error (HTTP 4xx/5xx)

```json
{
  "success": false,
  "message": "Human-readable message",
  "code": "VALIDATION_FAILED",
  "errors": { "field": "reason" },
  "meta": {
    "api_version": "1.0",
    "request_id": "a1b2c3d4e5f6g7h8",
    "duration_ms": 12
  }
}
```

## Error codes

| Code | HTTP | Meaning |
|------|------|---------|
| `VALIDATION_FAILED` | 422 | Invalid input |
| `AUTH_REQUIRED` | 401 | Login required |
| `AUTH_INVALID` | 401 | Bad credentials |
| `AUTH_FORBIDDEN` | 403 | Insufficient permissions |
| `NOT_FOUND` | 404 | Resource missing |
| `METHOD_NOT_ALLOWED` | 405 | Wrong HTTP method |
| `RATE_LIMITED` | 429 | Too many requests |
| `PAYMENT_FAILED` | 402 | Payment verification failed |
| `SERVICE_UNAVAILABLE` | 503 | Dependency offline |
| `UNKNOWN_ACTION` | 400 | Invalid `action` param |
| `INTERNAL_ERROR` | 500 | Unexpected server error |

## Rate limits

| Scope | Limit | Window |
|-------|-------|--------|
| General API | 120 req | 60 sec / IP |
| AI API | 20 req | 60 sec / IP |
| Market sync | 3 req | 300 sec / IP |

## Authentication (`/api/auth.php`)

| Action | Method | Auth | Description |
|--------|--------|------|-------------|
| `login` | POST | No | Email + password |
| `register` | POST | No | Create account |
| `logout` | POST | Session | End session |
| `me` | POST/GET | Session | Current user + CSRF token |
| `forgot_password` | POST | No | Send reset email |
| `reset_password` | POST | No | Set new password |
| `contact` | POST | No | Contact form |

## Marketplace (`/api/marketplace.php`)

| Action | Auth | Description |
|--------|------|-------------|
| `products` | No | List products (`search`, `category`) |
| `product` | No | Single product (`id`) |
| `cart` | Yes | Get cart |
| `cart_add` | Yes | `product_id`, `qty` |
| `cart_update` | Yes | `product_id`, `qty` |
| `cart_remove` | Yes | `product_id` |
| `checkout` | Yes | Shipping fields + `gateway` |
| `orders` | Yes | List user orders |
| `order` | Yes | Order detail (`ref`) |
| `wishlist` | Yes | Wishlist product IDs |
| `wishlist_toggle` | Yes | `product_id` |

## Market data (`/api/market.php`)

| Action | Auth | Description |
|--------|------|-------------|
| `latest` | No | Latest crop prices |
| `crops` | No | Crop list |
| `sync` | Admin | Trigger price sync job |

## AI (`/api/ai.php`)

| Action | Fields | Description |
|--------|--------|-------------|
| `chat` | `prompt`, optional `system` | Claude chat |
| `market_brief` | — | Market summary |
| `seller_strategy` | — | Listing advice |
| `generate_listing` | product fields | Listing copy |
| `fertilizer_advice` | crop context | Fertilizer plan |
| `disease_advice` | symptoms | Disease help |
| `harvest_plan` | crop | Harvest checklist |

## Payment verify (`/api/payment_verify.php`)

POST (session + CSRF): `gateway`, `reference`, `order_id`

Supported gateways: `paystack`, `flutterwave`, `wallet`, `manual`, `iqpbox_wallet`

## Examples

```bash
# List products
curl "https://example.com/api/v1/marketplace.php?action=products"

# Login
curl -X POST https://example.com/api/v1/auth.php \
  -d "action=login&email=buyer@example.com&password=secret"

# Add to cart (with session cookie)
curl -X POST https://example.com/api/v1/marketplace.php \
  -b "PHPSESSID=..." \
  -d "action=cart_add&product_id=1&qty=5"
```

## Migration

Run `php scripts/migrate.php` to create `api_logs` and `api_keys` tables.

Generate an API key (SQL):

```sql
INSERT INTO api_keys (name, key_hash, scopes)
VALUES ('integration', SHA2('your-secret-key-here', 256), 'read,write');
```

Send header: `X-API-Key: your-secret-key-here`

## Partner API (v12, read-only)

For partners' systems (buyers, aggregators, price trackers). Staff create a key in Admin → 🤝 Partners → Partner API keys;
it is shown once and stored only as a SHA-256 hash. Send it in the `X-API-Key` header. 600 requests an hour per key.

| Request | Returns |
|---|---|
| `GET /api/v1/partner.php?resource=products[&limit=100&offset=0&category=<slug>&updated_since=2026-12-01]` | live listings: `id, name, price, currency, unit, stock, category, updated_at, url` |
| `GET /api/v1/partner.php?resource=prices` | checked market prices (never estimates): `product, price, currency, unit, confidence, basis, region, source, source_url, source_date` |

| `GET /api/v1/partner.php?resource=business&topic=orders[&period=today\|week\|month]` | v15.15, `business` scope only (the owner's IQP voice assistant): `{count, value_ngn, pending}`: paid orders placed in the period, their total, and paid orders not yet delivered/cancelled (all time) |
| `GET /api/v1/partner.php?resource=business&topic=rider-jobs` | `{open, accepted, picked_up, delivered_today}` |
| `GET /api/v1/partner.php?resource=business&topic=payouts[&period=…]` | `{count, total_ngn}`: seller and rider payouts paid in the period |
| `GET /api/v1/partner.php?resource=business&topic=disputes` | `{pending}`: disputes open or in review |
| `GET /api/v1/partner.php?resource=business&topic=top-products[&period=…]` | v15.16: `{top: [{name, qty, value_ngn}], slow: [{name, stock, days_listed}]}`: the five best sellers by paid value in the period, and up to five live listings in stock with no paid sale in the period |
| `GET /api/v1/partner.php?resource=business&topic=escrow[&period=…]` | v15.16: `{held_ngn, held_count, disputed_ngn, disputed_count, released_ngn}`: buyers' money held now, the disputed part, and money released in the period |
| `GET /api/v1/partner.php?resource=business&topic=people[&period=…]` | v15.16: `{new_buyers, new_sellers, active_sellers, riders_approved, riders_online}` |
| `GET /api/v1/partner.php?resource=support[&limit=20]` | v15.16, `support` scope only (the owner's IQP assistant): open and in-review disputes, newest first: `{id, order_ref, category, subject, description, status, opened_at, opened_by: {role, first_name}, against: {role, first_name}, order_total_ngn, items: [{name, qty}]}`. No emails, phones, addresses, surnames or account details |

Errors: 401 missing or revoked key, 403 the key may not read that resource, 429 over the hourly limit, 400 a bad `topic` or `period`.
No buyer or seller contact data is available through this API. `business` returns totals and product names only; `support` returns open disputes with first names only, for the owner's assistant.

## v14 endpoints
- `GET /api/weather.php?action=cities` and `GET /api/weather.php?city=<id or slug>`: 7-day forecast (Open-Meteo) with farm reminders, cached 3 hours.
- `GET /api/export.php?action=rules` (public): export rules by destination with documents, note, sources and `checked_at` (null = not yet checked by staff). `GET ?action=table&product_id=` (seller, own product): which destinations its documents are ready for.
- `GET /api/agent.php?action=status`: `{enabled, signed_in, left_today, web_search}`.
- `POST /api/agent.php` (JSON or form, with CSRF token) `{action:"chat", text, conversation_id?, context?{page,product,order,city}, image?{media_type,data}}` → `{reply, sources:[[title,url]], actions:[{id,kind,title,summary}], client:[{kind:"walk_to",city,stall_id?,market_id?,label}], conversation_id, left_today}`. Photos up to 4 MB (JPG, PNG, WebP, GIF).
- `POST /api/agent.php {action:"confirm"|"cancel", id}` (signed in): runs or cancels an action card through the site's own services. Cards expire after 1 hour and run once.

## IQP Rider (v15.0) — `api/rider.php`

Signed-in users only; POST needs the CSRF token (`csrf_token` field or `X-CSRF-Token` header; `action=me` returns one).
GET: `me`, `quote&lat&lng` (cart sellers' rider fees), `jobs&lat&lng` (approved riders), `active`, `earnings`,
`order&ref` (buyer, the order's sellers, staff), `pickup_point`, `doc&rider&which` (rider or staff), `admin&status`,
`admin_jobs` (staff). POST: `apply` (nin, vehicle, plate, state, lga, id_photo, selfie files), `online`, `accept`,
`release`, `pickup` (job, code), `deliver` (job, code, photo, lat, lng, accuracy), `pickup_point` (sellers),
`review`, `settings` (staff). Checkout (`api/marketplace.php action=checkout`) accepts `drop_lat`, `drop_lng` and
`rider_sellers` (comma-separated seller ids); the fee is recomputed on the server.
