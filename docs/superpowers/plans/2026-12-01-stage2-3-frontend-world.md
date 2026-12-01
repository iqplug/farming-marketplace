# Stage 2 (front end) + Stage 3 (Farm World v4 + B2B) Implementation Plan

> Executor: superpowers:executing-plans (native). Ledger: `.superpowers/sdd/2026-12-01-stage2-3-frontend-world/progress.md`.
> Spec: "IQP Full Rebuild Prompt (v4)" (https://claude.ai/artifact/UxHxB9G86TUztdPCy7BPFg), Phases 3, 4, 5, 6.
> Owner decisions: design **B "Market sign"** (owner did not pick; recommended option, stated to owner 1 Dec 2026); Stage 3 may use **free open-licence (CC0) model packs**; deliver ONE zip with stages 1+2+3.

**Goal:** a fast, accessible, findable marketplace in one visual system, and a Farm World where you can drive, see real visitors as people and cars, and run a B2B request → quote → escrow → delivery flow in the world.

**Architecture:** keep PHP 8 + MariaDB + React 18 UMD; build step runs here (esbuild), the zip ships built files only. Farm World stays on three.js r187; CC0 models are converted FBX→GLB with FBX2glTF and compressed with gltf-transform here; only `.glb` + licence files ship.

## Global constraints (from spec and Stage 1)
- Everything shown is real; only real people counted; extras never counted, never named, never messaged.
- No game layer: driving allowed; no missions, points, damage, fuel, police, races, in-world money.
- No Rockstar/GTA assets or names; no stock/Google images. CC0 sources only, each with its licence file in `world/models/LICENSES/`.
- cPanel: no Node/Composer on the host; built assets committed.
- Secrets never printed or packaged.
- Budgets: Low tier first view ≤ 1.5 MB / 30 fps target on mid Android (real-device check is the owner's); Medium ≤ 3 MB.
- Every task: failing test first where behaviour is testable; visual tasks verified by screenshot review.

## Design B tokens
paper #FFFFFF · ink #1B1D1A · muted #5E655C · line #E2E6DF · field #F3F5F1 · green #12633A · pepper #C8341C · plantain #F2C230 · board #1F2A22.
Type: Archivo Black (display), Archivo variable (body), self-hosted woff2 (OFL). Scale 14/16/18/22/28/40/62. Radius 6 (signs), 10 (controls), 14 (cards). Focus ring 3px plantain.

## Stage 2 tasks
- **S2-1 Build + modules:** move the inline app out of `index.html` into `src/app/*.js` (one file per page/component group), bundle with esbuild to `assets/app/app.<hash>.js` (+ `assets/app/manifest.json`); self-host React 18.3.1 UMD in `assets/vendor/`. Test: page loads with no console errors with the CDN blocked; `real_content.py`, `smoke.py` green.
- **S2-2 Tokens + fonts + restyle:** `assets/css/tokens.css`, `assets/fonts/` (Archivo, Archivo Black + OFL.txt); map the SPA's dark palette to tokens; header one row on phones + bottom bar (Home, Shop, Farm World, Orders, Account); one help button instead of three; homepage ≤ 5 phone screens; breakpoints 480/768/1024/1280. Test: Playwright overlap/overflow check at 360/390/768/1280; screenshot review.
- **S2-3 Real URLs + server HTML:** `/shop`, `/product/<slug>`, `/b2b`, `/rfq/<id>`, `/orders/<ref>`, `/messages`, `/blog/<slug>`, `/farm-world` → `page.php` prints title/description/OG/canonical + server-rendered main content for shop, product, blog, b2b, then mounts the app; `?tab=` links 301 to the new URL; SPA navigation uses `history.pushState`; sitemap lists products and blog. Test: curl each URL → 200, unique `<title>`, product name in HTML before JS; `?tab=shop` → 301 `/shop`.
- **S2-4 Errors + guests:** crash screen "Something went wrong. Reload" + `api/client_error.php` (rate-limited log); guests: no 401s on load, prices fetched once, guest cart visible with sign-in at checkout. Test: network log on first load has no 4xx; cart as guest shows items.
- **S2-5 Images:** SVG logo, favicon set < 10 KB, WebP product images 400/800/1200 via `scripts/images/convert_products.php` (GD), `srcset` + `loading=lazy` + width/height. Test: home transfer size budget; Lighthouse-style check of image bytes.
- **S2-6 Accessibility:** labels on all fields, one `h1` per page, focus-visible, reduced motion, touch targets ≥ 44 px, text ≥ 14 px. Test: Playwright a11y scan (labels, h1, tap sizes) on 10 pages.
- **S2-7 Admin look:** admin uses tokens and its own header on every admin page, fits 390 px, no WhatsApp button, empty states for charts; split `admin/index.php` sections into `admin/sections/*.php` with no behaviour change. Test: `admin_e2e.py` (all sections render), 390 px screenshot.
- **S2-8 Copy:** sentence case, no vendor names in customer copy, meta fixes. Test: `real_content.py` additions.

## Stage 3 tasks
- **S3-1 Asset pipeline:** `scripts/world/assets/build_models.sh` (FBX2glTF + gltf-transform: dedupe, weld, simplify LODs, meshopt/quantize, KTX2 not required); sources: Quaternius CC0 (Animated Men/Women Characters, Public Transport, Basic Car, Realistic Car, TreePack, Desert Pack, Farm Animals, Food Pack, Modular Street), pmndrs/assets CC0 HDRIs (sky, sunset, dawn, night). Output `world/models/*.glb`, `world/env/*.hdr|.exr`, `world/models/LICENSES/*.txt`, `world/models/manifest.json` (file, bytes, source, licence). Test: manifest lists every shipped file with a CC0 source; total Low-tier bytes within budget.
- **S3-2 Loader + LOD:** `world/js/assets.js` (GLTFLoader + meshopt decoder, cache, tier-aware set), fallback to v3 procedural models if a file fails. Test: world loads with models blocked (fallback) and with models (no console errors).
- **S3-3 People:** real visitors' avatars use the CC0 animated characters (skin/outfit choice kept), walk/run/idle blended; extras use the same models via instancing/baked poses, fade out one-for-one as real visitors arrive; extras have no name tag. Test: `world_counts.py` still green; extras count drops when a second visitor joins.
- **S3-4 Vehicles + driving:** parked vehicles at motor parks (car, keke, okada, pickup; danfo bus from Public Transport pack); E / car button to drive and park; arcade handling; 40 km/h streets, 15 km/h near markets; market cores walk-only; 2D collision grid from buildings/kerbs; stop for any person ahead; extra traffic yields; phone controls; chase/first-person camera; sync vehicle state 10 Hz WS / 2 Hz polling (presence row gains `veh`, `spd`). Test: Playwright drives into a wall (stops), toward a pedestrian (stops), into market core (blocked); two browsers see each other's vehicle.
- **S3-5 Look:** HDRI image-based lighting per time of day, wet roads after rain (SSR High, probe Medium), denser CC0 props and trees with wind sway, night lights kept; photo mode (hide UI, time of day, share stall picture). Test: screenshots day/dusk/night/rain at Low/Medium/High, no console errors.
- **S3-6 Streaming + bigger cities:** 200 m chunks with 3 LODs around the camera; `fetch_osm.py` radius 2 km for 37 state capitals + 10 largest African cities. Test: synthetic 2 km tile renders, chunk count bounded.
- **S3-7 Sound:** WebAudio procedural ambience (crowd murmur, traffic, generator hum) with volume + mute in menu; off on Data saver. Test: mute persists; no audio before first user gesture.
- **S3-8 Trade Desk (B2B):** building on every market forecourt; board of real open RFQs for the city (`/api/rfq.php`), empty state copy; post request in world; sellers see matching requests in their stall panel and quote; buyer compares quotes and messages; accept → B2B order at quoted price → existing checkout → per-seller escrow; My orders shows escrow stages, seller "dispatched" (waybill or photo), buyer "Confirm delivery" / "Report a problem" (opens dispute, holds escrow); wholesaler warehouse marker + directions; live updates over WS with polling fallback. Test: e2e PHP + Playwright: post → quote → accept → pay (simulated) → dispatched → confirm → escrow released; report problem → escrow disputed, auto-release skipped.
- **S3-9 Budgets + checks:** measure first-view bytes per tier; fps on software GL logged (real-device check listed for owner).

## Final
- Full suite (stage 1 tests + new), fresh install, docs (WORLD.md v4, CHANGELOG, GO_LIVE upgrade, KNOWN_ISSUES tested/not tested, model licences), final fresh review, fixes, package `iqp-farms-marketplace-v10.zip` (stages 1–3), push branch + PR to `iqplug/farming-marketplace`.
