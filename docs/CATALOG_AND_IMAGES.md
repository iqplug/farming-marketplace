# Catalog and images (123 products)

`database/catalog.json` holds **10 sample products** (priced placeholders) and **113 product slots** (name, category, unit, MOQ only). Slots have **price 0 and no image**, so they are seeded as `pending` (hidden). A product goes live only when it has **a real price > 0 and an image file**, and its image is not flagged BLOCKER.

## Workflow
1. `php scripts/check_images.php` → writes `database/image_checklist.csv` (slug → expected filename → MISSING/OK/WARN).
2. Add each photo as `assets/products/<slug>.jpg` (`.jpeg/.png/.webp` also work). Min 800px short side, under ~1.5 MB, no watermark.
3. Set the real price/stock/MOQ/origin: edit `catalog.json` and re-run `php scripts/seed_catalog.php`, **or** edit in the admin panel. Re-seeding never overwrites price/stock/status of a slot that still has price 0 in the JSON.
4. Re-run `seed_catalog.php`. Products with price + image go `active`.

## Image sourcing: what is safe
No tool here can take photographs, and this environment cannot download from Wikimedia, Unsplash or similar, so **no images were sourced for the 113 slots**. Options, safest first:
1. **Your own photos** of your actual stock (best: buyers see what they get; no licence issue). A phone on a plain background in daylight is enough.
2. **Photos from your suppliers/farmers** with written permission.
3. **Commissioned photographer**: get a written licence covering commercial web use.
4. **Openly licensed images** (CC0 / public domain on Wikimedia Commons, Pexels, Unsplash): read each licence; keep a record of source URL, author and licence per image; CC-BY needs visible attribution. Product photos should still match the real item you ship.
Do **not** use Google Images results or watermarked stock previews.

## Known blockers
- `ripe-plantain.jpg` has a visible **Vecteezy watermark**: hidden automatically; replace it.
- The other 9 sample photos are low-resolution web/stock images (`image_flag` says so). Replace them with your own.
