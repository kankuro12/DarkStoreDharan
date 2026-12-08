# DarkStore Android apps (Flutter)

One Flutter codebase builds three separate Play Store apps. They talk to the Laravel JSON API in `../routes/api.php`.

## Customer app
- Pick a delivery city (skipped automatically when only one city is open)
- Search, city homepage banners, browse by category, product detail with pack sizes and a quantity picker
- Bag kept on the phone, priced by the server (`POST /api/checkout/validate`), coupon preview
- Guest checkout with cash on delivery (`POST /api/orders`). Area/chowk/ward must be picked from the
  admin-managed delivery areas; optional "Use my current location" pins GPS for the rider
- Order list on this phone, live tracking (refreshes every 20s), call the rider, cancel before dispatch
- Track an order placed on the website by its order number

Online wallets (eSewa/Khalti/Fonepay) and customer login are website-only for now.

## Vendor app (`/api/vendor/*`)
Sign in with the same phone/email and password as the `/vendor` web panel.
- Home: what DarkStore owes you this month, product counts (live / in review / needs changes), stock DarkStore holds per pack with a low-stock filter
- Products: submit a product with pack sizes, SKU, barcode, weight and your supply price; edit while it is in review or sent back (edits go back to review); live products are read-only
- Sales: settlement for any date range (goods sold, paid to you, balance) by product. No customer or order data
- Sign-up, KYC documents and bank details stay on the website; unapproved accounts see their verification status

## Rider app (`/api/rider/*`)
Sign in with the same phone/email and password as the `/rider` web panel.
- Offers: go online/offline, see orders waiting for a rider (pay, distance, area, items, cash to collect), accept or skip. Refreshes every 15s
- Deliveries: today's earnings, drops and cash to collect; each order shows pick-up, customer, call and map buttons, items, and the next step (Picked up, Start delivery, Delivered / Could not deliver, Retry)
- Earnings: this week's pay and recent drops
- A suspended rider can still finish bags already in hand; the server enforces the step order

## Flavors: which app, which backend
Flavors are `<app><Env>`. The app part picks the store app, the env part picks the server, so nothing in the code changes between builds.

| App | Prod id (Play Store) | Name |
|---|---|---|
| `customer` | `com.darkstorenepal.darkstore` | DarkStore |
| `vendor` | `com.darkstorenepal.darkstore.vendor` | DarkStore Vendor |
| `rider` | `com.darkstorenepal.darkstore.rider` | DarkStore Rider |

| Env | API | Id / name | Plain http |
|---|---|---|---|
| `Dev` | LAN server (`http://192.168.254.12:8000`) | id + `.dev`, name + " Dev" | allowed |
| `Prod` | `https://darkstorenepal.com` | as above | blocked |

All six can sit on one phone at the same time. The addresses live in `lib/config.dart` (`envApiBase`);
update the dev one if your PC's LAN IP changes. For a one-off server add `--dart-define=API_BASE=http://<ip>:8000`.
Launcher icons per app are in `android/app/src/<app>/res` (sources in `assets/icon*.png`).

## Run
```sh
flutter pub get
flutter run --flavor customerDev   # start the LAN server first: php artisan serve --host 0.0.0.0 --port 8000
flutter run --flavor vendorDev
flutter run --flavor riderDev
```
In VS Code, pick an entry in Run and Debug (`.vscode/launch.json`).

Local test logins for the vendor and rider apps come from `database/seeders/OnboardingDemoSeeder.php`
(use the `approved` accounts; a rider also needs training marked complete before going online).

## Build for the Play Store
```sh
flutter build appbundle --flavor customerProd --release   # build/app/outputs/bundle/customerProdRelease/
flutter build appbundle --flavor vendorProd --release
flutter build appbundle --flavor riderProd --release
flutter build apk --flavor riderDev --release              # test APK against the LAN server
```
Without `--flavor` the build is `customerProd`. Release builds are currently signed with the debug key (Flutter
default). Set up an upload keystore before publishing; one keystore can sign all three apps.
