# IQP Farms on phones (v12)

The site is now an installable web app, and it can be packaged as an Android app for the Play Store.
Nothing here needs Node on cPanel. The Android build runs once on a computer.

## 1. Install from the browser (works now)

- `site.webmanifest`, `sw.js`, `offline.html` and the icons in `assets/images/icon-192.png` and `icon-512.png` make the site installable.
- **Android (Chrome):** open iqpbox.com, then menu ⋮ → **Install app** (or **Add to Home screen**).
- **iPhone (Safari):** Share → **Add to Home Screen**.
- With no connection the app shows a clear "You are offline" page. Public pages the visitor opened before (home, shop, prices, product pages, the FAQ, the haulage board) still open. Nothing from `/api/`, `/admin/`, payments or Farm World is ever stored on the phone.
- When you change `sw.js`, change `VERSION` at the top so phones drop the old copy.

## 2. Android app on the Play Store (Trusted Web Activity)

A Trusted Web Activity is a small Android app that opens iqpbox.com full screen in Chrome, with no browser bar.
Updates to the site show up in the app at once, with no new app release.

What you need on a computer (Windows, Mac or Linux): Node 18 or newer, and about 2 GB of disk space.
Bubblewrap downloads the Java and Android tools it needs the first time.

```bash
npm install -g @bubblewrap/cli
mkdir iqp-android && cd iqp-android
bubblewrap init --manifest https://iqpbox.com/site.webmanifest
#   Application ID: com.iqpbox.app   (or your own; it can never change after publishing)
#   Say yes to creating a signing key. Keep android.keystore and its passwords safe and backed up:
#   without them you can never update the app.
bubblewrap build
#   -> app-release-bundle.aab (upload to Play) and app-release-signed.apk (to test on a phone)
```

Then link the app to the site, so it opens without a browser bar:

1. Get the signing key's fingerprint: `keytool -list -v -keystore android.keystore` and copy the **SHA256** line (AA:BB:...).
2. If you use Play App Signing (the default), also copy the fingerprint shown in Play Console → your app → **Setup → App signing**.
3. In the site's `.env` set:
   ```
   ANDROID_PACKAGE=com.iqpbox.app
   ANDROID_CERT_SHA256=AA:BB:...,CC:DD:...
   ```
4. Check https://iqpbox.com/.well-known/assetlinks.json shows your package and fingerprints. (It shows `[]` until both are set.)

To publish: create the app in Google Play Console (one-time US$25 developer fee), upload the `.aab`, fill in the store listing,
content rating and data-safety form (the app collects what the website collects: account, orders, phone number), then send it for review.

## 3. iPhone App Store

Apple has no Trusted Web Activity. A store app that only wraps a website is often refused under App Store guideline 4.2.
For now, iPhone users install from Safari (step 1). A real iPhone app would need native features worth the review
(for example push notifications for order updates) and an Apple developer account (US$99 a year).

## What was tested

- The manifest, icons, service worker and offline page are covered by `tests/pwa_ui.py` (Chromium).
- `/.well-known/assetlinks.json` was checked with a sample package and fingerprint.
- The Bubblewrap build itself has **not** been run here (no Android tools in this environment). Follow the steps above and
  install the `.apk` on a phone before uploading to Play.
