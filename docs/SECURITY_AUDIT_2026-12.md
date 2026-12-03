# Security audit, December 2026

Scope: the whole code base (PHP site and API, admin, React shop, Farm World, the optional realtime server, build tools), its git history, and the server configuration that ships with it (`.htaccess`, `.user.ini`).
Every fix below has a test that failed before the fix and passes after it, except where marked "checked by reading" or "config".

Severity: **High**: an outsider can cause real harm without an account. **Medium**: needs an account, or leaks something that helps an attack. **Low**: hardening; hard to exploit or small impact.

## What was found and fixed

### 1. Secrets, environment and exposed files

| # | Severity | What was wrong | Fix | Test |
|---|---|---|---|---|
| 1.1 | Medium | The source and build folders `src/` and `tools/` could be downloaded (for example `/tools/build/package-lock.json`, `/src/app/00-core.js`). No secrets were in them, but they show an attacker how the site is built. | Added to the private-folder rule in `.htaccess`, with their own `Require all denied` file as a second layer. | `tests/security_exposure.py` |
| 1.2 | Low | The admin building blocks `admin/sections/*.php` and `admin/partials/*.php` answered when requested directly (with an error page). | `Require all denied` in both folders. The admin pages still include them. | `tests/security_exposure.py` |
| 1.3 | Low | Five old pages no longer linked anywhere (`pages/faq.php`, `marketplace.php`, `products.php`, `categories.php`, `blog.php`) still opened at `/pages/<name>.php`, outside the rest of the site's upkeep. | Deleted. The old addresses (`/faq.php`, `/products.php` …) still redirect to the current pages. | URL checks |

Checked and fine: no `.env`, key or password in any of the 50 commits of git history; no key in the shop bundle or Farm World code (keys are read on the server with `getenv`); `.env` sits outside the web folder or is blocked with every dot-file; `.env.example` holds no values; no backup, dump or debug files in the package; uploads can never run as PHP.

### 2. Authentication and access

| # | Severity | What was wrong | Fix | Test |
|---|---|---|---|---|
| 2.1 | Medium | An **admin** could make a **superadmin** account by importing a CSV with `role=superadmin`. That got around the rule that only a superadmin promotes people to staff. Imported accounts also got a weak 8-character random password. | The import gives only customer roles (buyer, farmer, wholesaler) and an unguessable password (people set their own with "Forgot password"). The import action moved to the admin-only list. | `tests/security_access.py` (a buyer cannot import); code reading for the role list |
| 2.2 | Medium | A seller on an order shared with other sellers saw **all** its lines: what the buyer bought from competitors and at what price. | Sellers see only their own lines, and their order list and order page show the total of their own part. The buyer and staff still see everything; strangers see nothing. | `tests/php/AuthSecurityTest.php` |
| 2.3 | Medium | Password-reset tokens were stored as they were emailed. Anyone who read the database (a leaked backup, for example) could reset any account that had a link outstanding. The expiry was written with PHP's clock and checked with the database's clock, which differ by several hours on many hosts (5 hours on the test machine), so links expired early or lasted too long. | Only the SHA-256 of the token is stored; the database sets and checks the expiry itself. Links sent before the update stop working (they last an hour at most anyway). | `tests/php/AuthSecurityTest.php` |
| 2.4 | Low | Sign-in skipped the password check when the email did not exist, so the response time showed which emails have accounts. Old password hashes were never strengthened on the customer sign-in. | Unknown emails go through the same bcrypt work (about 250 ms); a good sign-in upgrades any older hash to bcrypt cost 12. The admin sign-in does the same. | `tests/security_access.py` |

Checked and fine: passwords use bcrypt, cost 12; sessions are HttpOnly, Secure, SameSite=Lax, and get a new ID at sign-in; every admin page needs sign-in, two-step code and a staff role (an admin who has not passed the two-step code is treated as a buyer everywhere); messages, notifications, quotes, trades, Farm World stalls and billboards all check that the record belongs to the person asking; payment webhooks are verified separately.

### 3. Input and API protection

| # | Severity | What was wrong | Fix | Test |
|---|---|---|---|---|
| 3.1 | Medium | The shop API (cart, checkout) and the AI assistant accepted a signed-in POST **without the CSRF token**. The SameSite cookie blocks most cross-site attempts in current browsers; older browsers and same-site pages had no second check. | A new check (`csrf.api`) refuses any signed-in POST to the shop, AI and payment APIs that lacks the session's token, sent as `csrf_token` or the `X-CSRF-Token` header. Pages carry the token in a `csrf-token` meta tag and the shop sends it. It has its own name because the HTML forms register a different check called `csrf`. | `tests/security_access.py` (refused without, refused with a wrong one, works with the right one; "Add to cart" in a real browser) |
| 3.2 | Medium | The contact form had no limit of its own: one visitor could send 120 enquiry emails a minute to the office. | 5 messages an hour per visitor and 3 per sender address. | `tests/security_access.py` |
| 3.3 | Low | A line break in an email subject or address could add mail headers (such as `Bcc:`) on hosts that send through PHP's `mail()`. | `sendEmail` removes line breaks from the recipient, subject and sender for every email the site sends. | `tests/php/AuthSecurityTest.php` |
| 3.4 | Low | Data written into a few `<script>` blocks (admin charts, the two-step QR page) relied on default escaping. | Encoded with `JSON_HEX_TAG`, so text like `</script>` can never end the block. | checked by reading |

Checked and fine: no `dangerouslySetInnerHTML` in the shop, no `innerHTML` with user text in Farm World (it builds text nodes), and every user-written field in PHP pages goes through `h()`; all SQL uses prepared statements, and the few table or column names built into SQL come from fixed lists in the code; uploads are type-checked and re-encoded; sign-in, registration, reset, AI, messages, quotes, trade actions, listings and Farm World chat all have their own limits, on top of 120 API calls a minute per visitor.

### 4. Configuration and headers

| # | Severity | What was wrong | Fix | Test |
|---|---|---|---|---|
| 4.1 | Medium | The shop, auth and AI APIs passed database error text to the visitor (`PDOException` is a kind of `RuntimeException`, which those APIs show as-is). It names tables and SQL. | Database errors are logged and the visitor sees "Something went wrong". | checked by reading |
| 4.2 | Low | The Content Security Policy allowed the browser to contact `api.anthropic.com` (only the server does), and the CDN cdnjs for one script. | Both removed. The static-file policy also gained `frame-ancestors`, `base-uri` and `form-action`. | header checks |
| 4.3 | Low | `X-XSS-Protection: 1; mode=block` (an old browser filter that could be abused); HSTS was skipped when Cloudflare reached the site over plain HTTP; `X-Powered-By` could reveal the PHP version. | `X-XSS-Protection: 0`, HSTS also when `X-Forwarded-Proto` is https, `X-Powered-By` removed. | header checks |

Checked and fine: CORS allows only `https://iqpbox.com`, never `*` and never whatever origin the request names; debug output is off (`display_errors 0` in `.user.ini` and `.htaccess`; error details only when `APP_ENV=development`, and the example file says `production`).

### 5. Database and dependencies

| # | Severity | What was wrong | Fix | Test |
|---|---|---|---|---|
| 5.1 | High (only if the optional realtime server runs) | `ws` 8.18.0 in `realtime/` has published flaws: memory disclosure and memory-exhaustion denial of service. | Upgraded to 8.23.1 (same major version, `npm audit` now clean). | the server started, accepted a valid ticket, refused a forged one |
| 5.2 | Low | `esbuild` 0.24.2 (build tool, developer machine only) has a flaw in its dev server, which this project never runs. | Upgraded to 0.25.12; the built shop bundle is byte-for-byte the same. | rebuild |
| 5.3 | Low | The admin charts loaded Chart.js from a CDN without an integrity check. | The same file (Chart.js 4.4.1, MIT) is now served from `assets/vendor/`. | file served |
| 5.4 | Cleanup | Three finished one-off scripts in `tools/` and the five dead pages in 1.3. | Removed (git history keeps them). | |

Database access: one PDO connection with real prepared statements (`EMULATE_PREPARES` off) and exceptions on error.

## Not changed, and why

- **Inline scripts are still allowed by the CSP** (`'unsafe-inline'`). The pages embed their data and a few admin buttons use inline handlers. Removing it needs a nonce on every inline script across the admin. Worth doing as its own piece of work; the escaping above is what protects the site today.
- **4 moderate advisories remain in the 3D model tools** (`glob`/`minimatch` inside `@gltf-transform/cli`). They run only on a developer machine to prepare models, never on the server; npm's fix is a downgrade that breaks the tool.
- **React stays at 18.3.1** (the current 18 release). React 19 no longer ships the single-file build the site loads, so moving needs a different build setup.
- **Registration still says when an email is already registered.** That helps real users more than it helps attackers, and it is limited to 10 tries an hour per visitor.

## What you need to do

1. **Rotate any key or password you have pasted into a chat** (Paystack, Flutterwave, Anthropic, SMTP, database). Change it in the provider's dashboard, then in `.env` on the server.
2. In cPanel → MySQL Databases, give the site's database user only these privileges: SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, CREATE TEMPORARY TABLES, LOCK TABLES. It does not need DROP, GRANT or access to other databases. (Run migrations in phpMyAdmin under your cPanel account, which keeps full rights.)
3. Keep `APP_ENV=production` in the server `.env`.
4. If you run the realtime server, run `npm ci` in `realtime/` after uploading, then restart it.
