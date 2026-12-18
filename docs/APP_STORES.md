# IQP Farms and IQP Rider in the app stores (v15.1)

Both apps open the live websites (iqpbox.com and rider.iqpbox.com), so site updates reach the apps without a new
store release. Only the store listing, icons and the small native shell are in the stores.

| | Android (Google Play) | iPhone (App Store) |
|---|---|---|
| How | Trusted Web Activity (Chrome, full screen) built with Bubblewrap | Capacitor 9 shell (WKWebView) |
| Package / bundle id | `com.iqpbox.app`, `com.iqpbox.rider` (can never change after publishing) | same |
| Config | `mobile/android/<app>/twa-manifest.json` | `mobile/ios/<app>/capacitor.config.json` |
| Build | GitHub → Actions → **Android apps** (runs on every change, or "Run workflow") | GitHub → Actions → **iOS apps** (Simulator build only) |
| Account | Google Play Console, one-off US$25 | Apple Developer Program, US$99/year |
| Push notifications | Work (Chrome notification delegation) | Not yet: needs Apple Push (APNs) keys, next step after the account exists |

## Android: from test build to Play Store

1. **Test now.** Open the latest *Android apps* run, download `iqp-android-test` / `rider-android-test`, copy the
   `.apk` to an Android phone and install it (allow "install unknown apps"). Test builds use a throwaway key, so they
   show a browser bar at the top: expected until step 3.
2. **Make your upload key once** (keep the file and passwords forever; without them you can never update the app):
   `keytool -genkeypair -keystore iqp-upload.keystore -alias upload -keyalg RSA -keysize 2048 -validity 10000`
   (one for each app). Then in GitHub → Settings → Secrets and variables → Actions add, for KEY = IQP and RIDER:
   `ANDROID_KEYSTORE_B64_<KEY>` (output of `base64 -w0 iqp-upload.keystore`), `ANDROID_KEYSTORE_PASSWORD_<KEY>`,
   `ANDROID_KEY_PASSWORD_<KEY>`. Re-run the workflow: the artifacts are now `*-android-release`.
3. **Link the apps to the sites** so they open without a browser bar. In the site's `.env`:
   ```
   ANDROID_PACKAGE=com.iqpbox.app
   ANDROID_CERT_SHA256=<SHA-256 from the build summary>,<Play App Signing SHA-256 from Play Console>
   RIDER_ANDROID_PACKAGE=com.iqpbox.rider
   RIDER_ANDROID_CERT_SHA256=<...>,<...>
   ```
   Check https://iqpbox.com/.well-known/assetlinks.json and https://rider.iqpbox.com/.well-known/assetlinks.json.
4. **Publish.** In Play Console create each app, upload the `.aab`, fill in the listing (screenshots from a phone),
   content rating and Data safety (account, phone number, orders; the rider app also location while in use, ID photo
   and selfie for verification), privacy policy https://iqpbox.com/privacy. New personal developer accounts must run a
   closed test with testers for 14 days before production.
5. **New version:** raise `appVersionCode` (and `appVersion`) in the twa-manifest.json, push, upload the new `.aab`.

## iPhone

1. The *iOS apps* build shows both Xcode projects compile. It cannot sign: that needs the Apple Developer account.
2. With the account: on a Mac (or a cloud Mac such as Codemagic or Ionic Appflow), `cd mobile/ios/<app> && npm install
   && npx cap add ios && npx cap open ios`, set the team in Xcode, add the 1024 px icon (`AppIcon-1024.png`), Product →
   Archive → upload to App Store Connect.
3. **Review risk:** Apple guideline 4.2 refuses apps that are "just a website". Plan for native value before
   submitting: native push (APNs), and for the rider app background-free location prompts and camera use. Until then
   iPhone users can add both sites to the Home Screen (Share → Add to Home Screen), where push already works.
