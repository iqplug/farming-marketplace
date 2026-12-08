# Partners: what each partner receives and how they answer (v13)

IQP does not lend, store, inspect or insure goods itself. These services come from partners you sign an agreement
with. Each one stays OFF until its lines are in `.env`.

| Service | Who asks | What the partner receives | Switch on with |
|---|---|---|---|
| Pay later | A buyer, for an unpaid order of ₦20,000 or more | Name, email, phone, order reference and total | `PARTNER_PAY_LATER_NAME`, `PARTNER_PAY_LATER_EMAIL` |
| Cash advance | A seller, up to half of the escrow released to them in the last 90 days | Name, email, phone, amount, purpose, released total | `PARTNER_CASH_ADVANCE_NAME`, `PARTNER_CASH_ADVANCE_EMAIL` |
| Storage | A seller | Name, email, phone, product, quantity, weeks, location | `PARTNER_STORAGE_NAME`, `PARTNER_STORAGE_EMAIL` |
| Quality inspection | A buyer or seller of an open order | Name, email, phone, order reference and total | `PARTNER_INSPECTION_NAME`, `PARTNER_INSPECTION_EMAIL` |

## Consent

The user ticks: "I agree that IQP shares my name, phone, email and these details with <partner>. <partner>, not IQP,
decides and sets any fees." Nothing is sent without that tick. The privacy policy names partner requests.

## By email (default)

Each request is emailed to the partner's address. Staff record the partner's answer in Admin → 🤝 Partners, and the
user is told.

## By webhook (optional, for a partner with its own system)

Add for that service:

```
PARTNER_CASH_ADVANCE_WEBHOOK=https://partner.example/iqp
PARTNER_CASH_ADVANCE_SECRET=<at least 16 random characters, shared with the partner>
```

Each request is then also POSTed as JSON:

```
{"request_id": 42, "kind": "cash_advance", "created_at": "...", "user": {"name": "...", "email": "...", "phone": "..."},
 "amount": 50000, "currency": "NGN", "details": {...}, "callback_url": "https://iqpbox.com/api/webhooks/partner.php"}
```

with the header `X-IQP-Signature: sha256=<HMAC-SHA256 of the raw body with the shared secret>`.

The partner answers by POSTing to `callback_url`:

```
{"request_id": 42, "kind": "cash_advance", "status": "approved" | "declined" | "done", "note": "short message for the user"}
```

signed the same way with the same secret. IQP checks the signature and that the request belongs to that service, then
records the answer and tells the user. A partner can only answer requests of its own service.

## Before signing a partner

- A written agreement covering data protection (NDPA 2023), who carries the credit or goods risk, fees and complaints.
- Check the partner's licence where one is needed (a lender's CBN or state licence, a warehouse operator's SEC
  registration for warehouse receipts).
- One small real request end to end before announcing it.
