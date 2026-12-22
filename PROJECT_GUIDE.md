# DarkStore Dharan / DarkStore Nepal — Project Guide

> Evidence-based onboarding guide for maintaining this repository. Full business specification: `work.md`. Production notes: `deploy/README.md`, `deploy/REPORT.md`. Agent/coding rules: `AGENTS.md`.
> **Note on existing docs:** `KNOWLEDGE.md` is partially outdated (it predates the Flutter `mobile/` apps, post-payment/manual-transfer mode, weight-slab delivery charges, HMAC payment callback verification, and production Redis setup). Treat the code and this guide as current as of commit `61a4344`.

---

## 1. TL;DR

**DarkStore Dharan** (live at `https://darkstorenepal.com`) is a quick-commerce ("dark store") grocery platform for Nepal built as a **single-repo monolith + multi-flavor Flutter mobile app**:
- **Backend & Web:** PHP 8.4 (`^8.3`), Laravel `13.33.0`, Filament `5.8.4` (+ `awcodes/filament-curator 5.4.0`), Sanctum `4.5.0`, Socialite `5.31.0`, Blade + Tailwind CSS 4 + Vite 8 (`resources/js/app.js` is empty; storefront JS is inline in Blade).
- **Mobile (`mobile/`):** One Flutter (`sdk: ^3.13.5`) codebase compiled into **3 separate Android apps** (`customer`, `vendor`, `rider`) × 2 envs (`Dev`, `Prod`) talking to `routes/api.php`.
- **Database / Runtime:** SQLite locally; MariaDB 11.4 + per-account Redis (session/cache) + database queue on a Node-less DirectAdmin shared host.
- **Run locally (use `php84` / `composer84` on this machine per `AGENTS.md`):**
  ```bash
  composer84 run setup                 # install, .env, key, migrate, npm build
  php84 artisan migrate:fresh --seed   # demo cities, warehouses, catalog, riders, vendors
  php84 artisan serve                  # storefront http://localhost:8000 | /admin | /rider | /vendor
  npm run dev                          # Vite HMR (Tailwind CSS)
  php84 artisan test --compact         # PHPUnit 12 suite (in-memory SQLite)
  ```

---

## 2. Getting It Running

### Prerequisites
- **PHP 8.4** (`php84` / `composer84` wrappers on this machine; `composer.json` requires `^8.3`; production runs PHP 8.4.25).
- **Node.js & npm** (verified installed: Node `v26.15.0`, npm `12.2.3`) — needed locally for Vite builds (`npm run build`), because production has **no Node.js**.
- **SQLite** for local development & tests (`DB_CONNECTION=sqlite` in `.env.example`, `:memory:` in `phpunit.xml`). Production uses **MariaDB 11.4** (`DB_CONNECTION=mysql`).
- **Flutter SDK (`^3.13.5`)** — only required to run/build `mobile/` (not installed in this environment).
- **Key environment variables** (from `.env.example`, `config/services.php`, `deploy/.env.production.example`):
  - `PAYMENT_CALLBACK_SECRET` — HMAC-SHA256 secret for `POST /api/payments/callback` (`X-Signature` header). **Empty = all callbacks rejected (401).**
  - `SMS_DRIVER=log|sparrow`, `SPARROW_SMS_TOKEN`, `SPARROW_SMS_FROM`, `SPARROW_SMS_URL` — defaults to `log` locally.
  - `OTP_TEST_MODE=false`, `OTP_TEST_CODE=123456` — when `true`, rider/vendor signup OTPs accept `OTP_TEST_CODE` without sending SMS (login/password reset unaffected).
  - `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` — falls back to `'mock-client-id'` / `'mock-secret'` if unset.
  - `CURATOR_DEFAULT_DISK=public` — **required in production** so Filament Curator uploads render publicly while `FILESYSTEM_DISK=local` keeps KYC files private.
  - Production Redis: `SESSION_DRIVER=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=database`, `REDIS_HOST=/home2/darkstor/.redis/redis.sock`, `REDIS_PORT=0`.

### Commands

| Task | Command | Notes |
|---|---|---|
| Initial setup | `composer84 run setup` | Installs PHP & JS deps, copies `.env`, generates key, migrates, runs `npm run build` |
| Seed demo data | `php84 artisan migrate:fresh --seed` | Runs `DatabaseSeeder` + `OnboardingDemoSeeder` (password: `password`) |
| Dev server | `php84 artisan serve` (or `--host 0.0.0.0 --port 8000` for mobile LAN) | Local shortcut: `GET /local-admin-login` signs into first SuperAdmin (`APP_ENV=local` only) |
| Frontend HMR / build | `npm run dev` / `npm run build` | Compiled assets go to `public/build` |
| Run tests | `php84 artisan test --compact` | 39 Feature + 3 Unit test files, in-memory SQLite (`phpunit.xml`) |
| Format PHP | `vendor/bin/pint --dirty --format agent` | Required before finalizing PHP edits (`AGENTS.md`) |
| Admin CLI | `php84 artisan admin:manage` | Interactive TUI to create/manage staff admin users |
| Scheduled jobs | `php84 artisan kyc:check-expiry`, `sitemap:generate` | Plus `ReleaseExpiredReservations` job every 5 min (`routes/console.php`) |
| Mobile (dev) | `cd mobile && flutter run --flavor customerDev` (or `vendorDev` / `riderDev`) | Update LAN IP in `mobile/lib/config.dart` (`envApiBase['dev']`) or pass `--dart-define=API_BASE=http://<ip>:8000` |
| Mobile (release) | `cd mobile && flutter build appbundle --flavor <app>Prod --release` | `<app>` is `customer`, `vendor`, or `rider` |
| Production deploy | `npm run build && git add -f public/build && git commit && git push`, then SSH: `bash ~/domains/darkstorenepal.com/app/deploy/deploy.sh` | Resets `origin/main`, runs `composer install --no-dev`, `migrate --force`, rsyncs `public/` to `public_html/`, regenerates `public_html/index.php`, runs `artisan optimize` |

**Seeded local logins (password `password`):**
- Staff (`/admin`): `admin@darkstore.np` (SuperAdmin), `dharan.manager@darkstore.np` (WarehouseManager, Dharan), `picker@darkstore.np` (PickerPacker)
- Customer (`/`): `customer@darkstore.np`
- Riders (`/rider`) & Vendors (`/vendor`): `rider.{draft|submitted|needs_changes|approved}@darkstore.np` and `vendor.{draft|submitted|needs_changes|approved}@darkstore.np`

### Verification status
- **Unverified in this session:**
  - `php84 artisan test --compact` — could not be executed in this sandboxed shell because `/home/amrit-rijal/.local/bin/php84` delegates to `/home/amrit-rijal/.phpenv/versions/8.4.27/bin/php` (outside sandbox / unreachable; `/usr/bin/php` is PHP `8.5.13`). Run `php84 artisan test --compact` directly in your terminal to confirm baseline green status.
  - `flutter test` / `flutter build` — `flutter` is not installed in this environment.
  - **No CI config exists** (no `.github/workflows/`), so tests and formatting are enforced locally only.

---

## 3. Architecture

### System Overview

```mermaid
flowchart LR
    subgraph Clients
        Web["Storefront (Blade + Tailwind 4)"]
        AdminUI["Admin Panel (/admin, Filament 5)"]
        RiderUI["Rider Panel (/rider, Filament 5)"]
        VendorUI["Vendor Panel (/vendor, Filament 5)"]
        MobC["Flutter Customer App"]
        MobR["Flutter Rider App"]
        MobV["Flutter Vendor App"]
    end

    subgraph Laravel["Laravel 13 Application"]
        WebRoutes["routes/web.php\n(UseCustomerGuard -> customer)"]
        ApiRoutes["routes/api.php\n(public + auth:sanctum + app.account)"]
        Panels["Filament PanelProviders\n(web / delivery / vendor guards)"]
        Services["app/Services/*\n(Checkout, Pricing, Inventory,\nDelivery, Payment, Verification, Vendor)"]
        Models["app/Models/* + app/Enums/*"]
        Jobs["Scheduler & DB Queue\n(ReleaseExpiredReservations,\nSendOrderTrackingSms, kyc:check-expiry)"]
    end

    subgraph Storage["Data & External Services"]
        DB[("SQLite (dev) / MariaDB (prod)")]
        Redis[("Redis Socket (prod session/cache)")]
        Disk["local disk (private KYC)\npublic disk (Curator, popups)"]
        Ext["Sparrow SMS / Google OAuth /\nPayment Gateway Webhooks"]
    end

    Web --> WebRoutes --> Services
    MobC & MobR & MobV --> ApiRoutes --> Services
    AdminUI & RiderUI & VendorUI --> Panels --> Services
    Services --> Models --> DB
    Services --> Jobs --> DB
    Services --> Disk
    Services --> Ext
    Laravel --> Redis
```

### Entry Points
- **HTTP bootstrap:** `bootstrap/app.php` (routing, global `UseCustomerGuard` web middleware, `app.account` alias, JSON rendering for `api/*`) and `bootstrap/providers.php` (`AppServiceProvider`, `AdminPanelProvider`, `RiderPanelProvider`, `VendorPanelProvider`).
- **Autoload polyfill:** `bootstrap/polyfills/sort_direction.php` (loaded via `composer.json` `autoload.files` to patch a missing global `SortDirection` enum in `laravel/framework v13.33.0`).
- **Routes:**
  - `routes/web.php` — storefront, customer auth (email/password, Google OAuth, phone OTP, password reset), `/account/*`, `/cart/*`, `/checkout`, `/orders/{orderNumber}/*`, private KYC file proxy `/admin/kyc-documents/{document}/{side}`, static legal/help pages.
  - `routes/api.php` — JSON API used by the Flutter apps: cities, catalog, cart, checkout validation & placement, order lookup/tracking/cancel (bound by unguessable `order_number`), HMAC-signed `/api/payments/callback`, `/api/health`, `/api/rider/*`, `/api/vendor/*`, and shared partner self-service endpoints (`/{rider|vendor}/verification/*`, `password/*`, `location`, `support`).
  - `routes/console.php` — scheduled tasks: `ReleaseExpiredReservations` every 5 minutes, `sitemap:generate` daily, `kyc:check-expiry` daily at 06:00.
- **Mobile entry point:** `mobile/lib/main.dart` switches on `AppConfig.app` (`mobile/lib/config.dart`, driven by Android `appFlavor`) to boot `DarkStoreApp`, `VendorApp`, or `RiderApp`.

### Layers and Dependency Direction
`Controllers / Filament Pages & Resources` → `app/Services/*` → `app/Models/*` + `app/Enums/*`.
- Business logic lives in `app/Services/*` (not controllers or Blade views). Both web storefront controllers and JSON API controllers call the same services (`CartService`, `CheckoutService`, `PricingService`, `PaymentModeService`, `DeliveryOfferService`, `VerificationService`).
- `AppServiceProvider::boot()` registers morph aliases (`delivery_agent`, `vendor`), admin authorization Gates (`manage-riders`, `manage-vendors`, `manage-vendor-payouts`, `view-kyc-documents`), and a Blade view composer injecting `allCities`, `currentCity`, `cartItemCount`, `cartDetailed`, and `storeSettings` into `layouts.storefront` and `storefront.*`.

### Core Data Model (37 migrations)
- **Geography & Fulfillment:** `City` ↔ `Warehouse` (pivot `warehouse_city` with `priority` and `status`), `DeliveryZone` (admin-preset areas/chowks/wards with per-area fees), `DeliveryWeightSlab` (per-city or global weight brackets).
- **Catalog & Pricing:** `Category` (hierarchical) / `Brand` → `Product` (optional `vendor_id` for consignment, `$hidden`) → `ProductVariant` (SKU, weight, `supply_price` `$hidden`) → `ProductPrice` (per-city pricing).
- **Inventory:** `Inventory` (`warehouse_id` × `product_variant_id`, tracks `quantity` & `reserved_quantity`), `InventoryMovement` (append-only ledger), `StockReservation` (temporary holds with `expires_at` and status `reserved|confirmed|released|expired`).
- **Orders & Money:** `Customer` → `Address` → `Order` (snapshots totals, `delivery_charge_mode`, `delivery_weight_kg`, `rider_pay`, `offer_opened_at`) → `OrderItem` (snapshots customer price **and** `vendor_id`/`unit_supply_price`), `OrderStatusLog`, `Payment`, `PaymentAccount` (QR/bank transfer accounts for post-payment mode), `ReturnRequest`, `OrderOfferDecline`.
- **Partners & KYC:** `DeliveryAgent` (riders), `Vendor` (consignment suppliers), `KycDocument` (polymorphic `delivery_agent`/`vendor`, encrypted numbers, private `local` disk files), `LocationChangeRequest`, `VendorPayout`.
- **System / Promo:** `User` (staff with `UserRole`), `Setting` (key/value cached forever under `store_settings`), `Coupon`, `FreeDeliveryRule`, `Popup`, `AuditLog`, `OtpCode`, Sanctum `personal_access_tokens`.

### End-to-End Representative Flows

1. **Order Placement (`CheckoutWebController::process` or `Api\CheckoutController::placeOrder` → `CheckoutService::placeOrder`):**
   1. Checks global payment mode (`PaymentModeService::isPostpayment()`). In post-payment mode, forces `PaymentMethod::ManualTransfer`; in prepayment mode, rejects `manual_transfer`.
   2. Resolves customer's own `Address` (ownership enforced) or creates a new one via `DeliveryZone::resolveAddressArea()` (forces active city zone when zones exist).
   3. `WarehouseSelector::selectWarehouseForOrder()` picks the highest-priority active city warehouse that can fulfill **100%** of cart items (no split-warehouse fulfillment).
   4. `PricingService::calculate()` recomputes all prices server-side: city variant prices → coupon validation → `DeliveryFeeCalculator` (`area` vs `weight` slabs) → `FreeDeliveryMatrixService` waiver.
   5. `PaymentMethodService::resolveAvailableMethods()` validates COD/prepaid eligibility across global → city → zone → product rules.
   6. Inside one `DB::transaction`: `StockReservationService::reserve()` locks `inventories` rows sorted by `variant_id` (deadlock prevention), increments `reserved_quantity` (25 min hold for online gateways; configurable `payment_hold_hours`, default 24h, for `manual_transfer`), creates `Order` + `OrderItem` snapshots (including vendor supply price). COD orders immediately confirm stock (`StockReservationService::confirm()` → decrements `quantity` + `reserved_quantity` and writes `InventoryMovement` `Out` rows) and enter `OrderStatus::Confirmed`; prepaid/manual orders stay `Pending` until gateway webhook (`PaymentCallbackController`, HMAC-SHA256 verified) or staff "Mark paid" (`PaymentModeService::markManualPaymentReceived()`).
   7. Logs `OrderStatusLog` + `AuditLog`, increments coupon usage, clears session cart, and dispatches queued `SendOrderTrackingSms`.

2. **Rider Delivery Offer Board (`DeliveryOfferService`):**
   - When an unassigned order enters `processing`/`packed`/`ready_for_dispatch`, `offer_opened_at` opens the offer to available, approved, training-complete riders in that city (`DeliveryAgent::eligibleForDispatch()`).
   - Offer pay escalates over time per city config (`Order::currentOfferPay()`: `min(max, base + boost * floor(minutes / boost_minutes))`). Declines (`order_offer_declines`) hide an offer from that rider until pay increases.
   - `DeliveryOfferService::accept()` executes a **single conditional SQL `UPDATE`** checking `delivery_agent_id IS NULL` so concurrent riders or staff never double-assign; locks `orders.rider_pay`. Max 2 open deliveries per rider.

### Cross-Cutting Concerns
- **4 Session Auth Guards + Sanctum API Tokens (`config/auth.php`):**
  - `web` (`users` / `User`) → `/admin`
  - `customer` (`customers` / `Customer`) → storefront via `UseCustomerGuard` middleware (skips `admin*`, `rider*`, `vendor*`, and `X-Livewire` requests!)
  - `delivery` (`delivery_agents` / `DeliveryAgent`) → `/rider`
  - `vendor` (`vendors` / `Vendor`) → `/vendor`
  - `auth:sanctum` + `app.account:rider|vendor[,approved]` (`EnsureAppAccount`) → Flutter Rider & Vendor apps.
  - Separate password reset tables for riders (`rider_password_reset_tokens`) and vendors (`vendor_password_reset_tokens`) so cross-guard email collisions cannot reset another guard's account.
- **Authorization & Scoping:**
  - `WarehouseScope` confines `UserRole::WarehouseManager` (when `warehouse_id` is set) strictly to their warehouse. `HidesFromWarehouseManagers` hides global config Filament resources from them.
  - `EnsureRiderApproved` / `EnsureVendorApproved` confine unapproved partners to onboarding/status pages.
  - `KycDocumentFileController` serves private KYC images only through `auth:web` + `can:view-kyc-documents,document` with audit logging.
- **External Integrations:** Sparrow SMS (`App\Services\Sms\SmsService`), Google OAuth via Socialite (`config/services.php`), HMAC-signed payment gateway callback (`POST /api/payments/callback`), local `sendmail` in production.

---

## 4. Key Files and Modules

### Core Files to Know

| Path | Purpose | Why you would touch it |
|---|---|---|
| `bootstrap/app.php` | Routing, middleware (`UseCustomerGuard`, `app.account`), API JSON exceptions | Adding global middleware, route files, or exception rules |
| `bootstrap/polyfills/sort_direction.php` | Global `SortDirection` enum polyfill for Laravel `13.33.0` | Remove only after upgrading Laravel past the upstream bug |
| `app/Providers/AppServiceProvider.php` | Morph map, admin Gates, storefront Blade view composer (`store_settings`) | Adding new admin abilities or storefront-wide shared view data |
| `app/Providers/Filament/{Admin,Rider,Vendor}PanelProvider.php` | Configures the 3 Filament 5 panels, guards, discovery, middleware | Registering panel pages, plugins, guards, or home redirects |
| `routes/web.php` & `routes/api.php` | Storefront routes & JSON API (Customer, Rider, Vendor, Webhooks) | Adding any new HTTP endpoint or mobile API route |
| `routes/console.php` | Scheduled jobs (`ReleaseExpiredReservations`, sitemap, KYC expiry) | Adding/changing cron schedules |
| `config/auth.php` | 4 guards, 4 providers, 4 password brokers | Auth/session/reset changes |
| `config/services.php` & `config/otp.php` & `config/kyc.php` & `config/nepal.php` | External credentials, OTP test mode, KYC rules, Nepal provinces/banks | Changing SMS/OAuth/callback config or Nepal lookup tables |
| `app/Services/Checkout/CheckoutService.php` | Atomic order placement, stock reservation, prepaid confirmation | Changing checkout lifecycle, order snapshots, or payment hooks |
| `app/Services/Pricing/PricingService.php` | Authoritative server-side subtotal, coupon, delivery fee, grand total | Adding taxes, discounts, or fee rules |
| `app/Services/Delivery/DeliveryFeeCalculator.php` | `area` vs `weight` slab delivery fee engine | Changing delivery charge logic |
| `app/Services/Payment/PaymentModeService.php` & `PaymentMethodService.php` | Prepayment vs post-payment mode, manual transfer verification, COD rules | Adding payment gateways or payment eligibility rules |
| `app/Services/Fulfillment/WarehouseSelector.php` | Picks 100%-fulfillable city warehouse by priority | Changing warehouse routing / multi-warehouse logic |
| `app/Services/Inventory/{StockReservationService,InventoryService,InventoryLedgerService}.php` | Row-locked stock holds, permanent deductions, append-only ledger | Any stock adjustment, transfer, cancel, or restock logic |
| `app/Services/Delivery/{DeliveryOfferService,RiderDeliveryService}.php` | Offer board, atomic accept, pay boost, rider step transitions | Changing dispatch, rider pay, or delivery workflow |
| `app/Services/Verification/{VerificationService,LocationChangeService,PartnerKycSpec}.php` | Partner KYC state machine, auditing, expiry/suspension | Changing rider/vendor onboarding or KYC rules |
| `app/Services/Vendor/VendorSettlementService.php` | Consignment vendor payable/paid/balance statement (no customer PII) | Changing vendor accounting or adding partial-return netting |
| `app/Filament/Pages/{WarehouseOperations,DeliveryCharges,PaymentSettings,AdminManual}.php` | Custom admin operational & super-admin config screens | Updating warehouse Kanban, delivery/payment settings, or built-in manual |
| `app/Filament/Shared/*` | Shared KYC forms, onboarding wizard, `AuditedUpdate`, `PhoneOrEmailLogin`, `VerificationActions` | Touching rider/vendor admin or onboarding UX (affects both!) |
| `app/Support/WarehouseScope.php` & `app/Filament/Concerns/HidesFromWarehouseManagers.php` | Multi-warehouse staff data isolation | Required when adding any new warehouse-scoped or global admin resource |
| `app/Http/Controllers/Api/PaymentCallbackController.php` | HMAC-SHA256 verified gateway webhook handler | Integrating real eSewa/Khalti/Fonepay signatures |
| `resources/views/layouts/storefront.blade.php` & `resources/views/storefront/*` | Storefront UI (Blade + Tailwind 4 + inline JS) | Changing storefront pages, cart drawer, checkout, tracking, popups |
| `mobile/lib/main.dart`, `config.dart`, `api.dart`, `models.dart` | Flutter multi-flavor entry, env/API URLs, HTTP client, data models | Updating mobile API contracts or dev LAN server URL |
| `mobile/lib/{screens,vendor,rider,partner}/*` | Customer, Vendor, Rider screens and shared partner auth/KYC flows | Mobile UI changes (note API changes often require updating `models.dart`) |
| `deploy/deploy.sh` & `deploy/.env.production.example` | Production deployment script & server env template | Changing deployment steps or adding required production env vars |

### Git Activity Hotspots (Signal, Not Verdict)
Top churn files across the 70-commit history (`git log --name-only`):
1. `CheckoutService.php`, `CheckoutWebController.php`, `layouts/storefront.blade.php` (9 commits each)
2. `routes/web.php`, `DeliveryAgent.php`, `OrderResource.php`, `admin-manual.blade.php` (8 commits each)
3. `storefront/home.blade.php`, `storefront/checkout.blade.php` (7 commits each)

### Generated, Vendored, or Non-App Areas (Ignore / Clean Up)
- `vendor/`, `node_modules/`, `public/build/` (compiled Vite assets — **must be force-committed** for deploy), `storage/`.
- Root ad-hoc dev artifacts (not part of the app): `browser_*.png`, `capture_screenshots.cjs`, `test_cart.cjs`, `seed_city.php`.
- `CLAUDE.md` — still contains the generic Laravel Boost bootstrap snippet; real agent rules live in `AGENTS.md`.
- `resources/views/welcome.blade.php` — unused Laravel starter view.

---

## 5. Conventions

Verified from codebase + `AGENTS.md`:
- **PHP Style & Typing:** PHP 8.4, constructor property promotion, explicit parameter and return types, curly braces on all control structures, TitleCase Enum cases (`OrderStatus::ReadyForDispatch`, `PaymentMethod::ManualTransfer`). Always run `vendor/bin/pint --dirty --format agent` after editing PHP.
- **Business Logic Placement:** Put logic in `app/Services/<Domain>/*Service.php` with constructor-injected collaborators and PHPDoc array shapes (example: `app/Services/Pricing/PricingService.php:12-43`, `app/Services/Payment/PaymentModeService.php:25-65`).
- **Database Safety (MySQL vs SQLite):** Keep index names `<= 64` chars, drop foreign keys before dropping their indexes, and resolve real index names via `Schema::getIndexes()` (see `deploy/REPORT.md:35-56`).
- **Auditability & Hidden Fields:** Record sensitive mutations via `AuditLog::record(...)` (`app/Services/Checkout/CheckoutService.php:232-244`). When editing models with `$hidden` attributes (`supply_price`, `vendor_id`, etc.) in Filament, use `AuditedUpdate::withHiddenFields` so Filament's `attributesToArray()` doesn't null them out.
- **Filament 5 Gotchas:**
  - Closures inject by parameter name — always name query builder arguments `$query` (never `$q`), or Filament injects an empty Builder.
  - Disabled form fields are still validated — make `required` conditional on editability.
  - Editing `Setting` outside Filament requires clearing the `store_settings` cache (`Cache::forget('store_settings')`).
- **JSON API Shape:** Returns `{ "success": true|false, "message"?: "...", ... }` with Laravel 422 validation errors (`errors` map) and optional machine-readable `code` (e.g., `not_approved`). Example: `app/Http/Controllers/Api/CheckoutController.php:90-118`, `app/Http/Middleware/EnsureAppAccount.php:37-43`. The Flutter `Api` client (`mobile/lib/api.dart:65-82`) relies directly on `success == false`, `message`, `errors`, and `code`.
- **Tests (PHPUnit 12, not Pest):** Feature tests in `tests/Feature/<Domain>/*Test.php` use `RefreshDatabase` and shared fixture helpers (`Tests\Concerns\CreatesOnboardingFixtures`), testing both services and Filament Livewire pages (`Livewire::test(...)`). Example: `tests/Feature/Payment/PaymentModeTest.php:30-100`.
- **Commits:** Conventional-commit style (`feat(payment): ...`, `feat(delivery): ...`, `feat(mobile): ...`, `fix(storefront): ...`, `build: ...`).

---

## 6. How to Add a Feature Safely

### Real Precedent: Prepayment vs. Post-Payment Mode (commit `0d8813f`)
Adding a cross-cutting checkout/payment feature touched these layers cleanly in one commit (26 files):
1. **Schema & Model:** `database/migrations/2026_12_11_000002_create_payment_accounts.php`, `app/Models/PaymentAccount.php`, `app/Enums/PaymentMethod.php`.
2. **Domain Service:** `app/Services/Payment/PaymentModeService.php` + integrations in `PaymentMethodService.php`, `CartService.php`, `CheckoutService.php`.
3. **Admin Panel (Filament):** `app/Filament/Pages/PaymentSettings.php` (+ Blade view), `app/Filament/Resources/PaymentAccounts/PaymentAccountResource.php` (+ `ManagePaymentAccounts.php`), updated `OrderResource.php` and `SettingResource.php`.
4. **Web Storefront:** `CheckoutWebController.php`, `OrderTrackingWebController.php`, `checkout.blade.php`, `tracking.blade.php`, `partials/payment-instructions.blade.php`.
5. **JSON API:** `Api/CheckoutController.php`, `Api/OrderController.php`.
6. **Mobile (Flutter):** `mobile/lib/models.dart`, `checkout_screen.dart`, `order_screen.dart`, `rider/rider_app.dart`, `mobile/test/widget_test.dart`.
7. **Backend Tests & Build:** `tests/Feature/Payment/PaymentModeTest.php` (214 lines) + follow-up `61a4344` committing `public/build`.

### New Feature Checklist
1. **Design & Migrations:** Add migration via `php84 artisan make:migration --no-interaction`. Verify MySQL compatibility (index names `<= 64` chars, FK drop order).
2. **Model / Enum:** Update/create Eloquent models & casts; mark any vendor/internal fields `$hidden` if they must never leak to customers.
3. **Service Layer:** Put business rules in `app/Services/*`. Keep transactions atomic (`DB::transaction`), lock inventory rows sorted by `variant_id`, and write `AuditLog::record()` for state/money changes.
4. **Admin / Partner Panels:** Add/update Filament resources or pages.
   - Apply `HidesFromWarehouseManagers` if it is global config, OR scope queries via `WarehouseScope::managedWarehouseId()` if it is warehouse-operational.
   - Gate sensitive actions with `AppServiceProvider` Gates or `UserRole` checks.
   - Update `resources/views/filament/pages/admin-manual.blade.php` if staff workflow changes.
5. **Storefront & API:** Wire thin controllers in `app/Http/Controllers/Storefront` and `app/Http/Controllers/Api` delegating to the service.
6. **Mobile Sync (if API payload/flow changed):** Update `mobile/lib/models.dart`, `api.dart`, and the affected app flavor(s) (`screens/`, `vendor/`, `rider/`, `partner/`).
7. **Tests & Formatting:** Add PHPUnit feature tests (`php84 artisan make:test --phpunit ...`), run `php84 artisan test --compact`, run `vendor/bin/pint --dirty --format agent`.
8. **Frontend Assets (if Blade/CSS changed):** Run `npm run build` and `git add -f public/build` before pushing for production deploy.

### Key Risks & High-Blast-Radius Areas
- **Shared Partner Code (`app/Filament/Shared/*`, `PartnerAccountController`, `HasKyc`, `VerificationService`, `mobile/lib/partner/*`):** Any edit affects **both** Riders and Vendors simultaneously.
- **Guard Isolation (`UseCustomerGuard`, `config/auth.php`, `EnsureAppAccount`):** Breaking the `! $request->hasHeader('X-Livewire')` or `admin*|rider*|vendor*` exclusion in `UseCustomerGuard` breaks Livewire requests across all three Filament panels.
- **Vendor Privacy Boundary:** Customers must never receive `vendor_id` or `supply_price`, and vendors must never see customer names/phones/addresses or order IDs (`VendorGuardSeparationTest`, `VendorSettlementService`).
- **Dual-App Contract:** Changing JSON response keys in `routes/api.php` controllers without updating `mobile/lib/models.dart` breaks the Flutter apps (and vice versa if mobile ships before backend deploys).
- **Stock & Concurrency:** Never mutate `inventories.quantity` directly outside `InventoryService` / `StockReservationService` — doing so bypasses row locks and breaks the append-only `inventory_movements` ledger.

---

## 7. Health and Risks

- **Test Coverage:** Strong backend test footprint — **39 Feature test files** and **3 Unit test files** covering checkout, inventory ledger, warehouse scoping, customer guard isolation, KYC lifecycle/expiry, rider offers/dispatch, vendor catalog/settlement, delivery charge modes, and payment modes. Mobile has only **1 test file** (`mobile/test/widget_test.dart`).
- **No CI Pipeline:** No GitHub Actions or automated test/lint runner on push; regressions rely on discipline running `php84 artisan test`, `pint`, and `flutter test` locally.
- **Laravel 13.33.0 Polyfill:** `bootstrap/polyfills/sort_direction.php` patches a missing `SortDirection` enum in `laravel/framework v13.33.0` (`composer.lock`). Watch for conflicts or removal eligibility on framework upgrades.
- **Security & Production Caveats:**
  - `PaymentCallbackController` validates HMAC-SHA256 `X-Signature` against a shared `PAYMENT_CALLBACK_SECRET`, **not** native eSewa/Khalti/Fonepay gateway SDK/API verification yet (inference: an intermediary or custom webhook verifier is expected to sign callbacks, or native gateway verification still needs to be implemented).
  - Google OAuth in `config/services.php` defaults to `'mock-client-id'` / `'mock-secret'` when env vars are missing — ensure real values are set or disable Google login button if unused.
  - `mobile/README.md` notes release builds are currently signed with the Flutter **debug key**; an upload keystore is required before Play Store submission.
  - `VendorSettlementService` (`app/Services/Vendor/VendorSettlementService.php:14`) explicitly documents a shortcut: partial returns are not netted per line against vendor payouts.
  - Production runs `queue:work --stop-when-empty --max-time=55` via per-minute cron (up to ~60s delay on queued SMS/emails).
- **Documentation Drift & Clutter:**
  - `KNOWLEDGE.md` has multiple outdated claims (says "Three auth guards", "no Redis", "Payment callback has no gateway signature check", misses `mobile/`, `PaymentModeService`, `DeliveryFeeCalculator`, and most rider pages).
  - `README.md` is still the stock Laravel README; `CLAUDE.md` is still the generic Boost bootstrap template.
  - Root directory has untracked-style ad-hoc scripts/screenshots (`browser_*.png`, `capture_screenshots.cjs`, `test_cart.cjs`, `seed_city.php`).

---

## 8. Open Questions

Things not determinable from the repository alone (check with the previous maintainer or server):
1. **Actual local test baseline:** Because `php84` (`~/.phpenv/versions/8.4.27/bin/php`) and `flutter` were unavailable in this sandbox, do `php84 artisan test --compact` and `cd mobile && flutter test` currently pass 100% on your machine?
2. **Production payment gateway status:** Is `PAYMENT_CALLBACK_SECRET` configured on `darkstorenepal.com` with a real eSewa/Khalti/Fonepay bridge, or is production currently running in `postpayment` (manual QR/bank transfer) or COD-only mode?
3. **Production SMS & Google OAuth:** Are live Sparrow SMS credentials and Google OAuth credentials configured in production `app/.env` (`deploy/CREDENTIALS.local.md` is gitignored and was not read)?
4. **Play Store release status & keystore:** Have any of the 3 Flutter apps (`customer`, `vendor`, `rider`) been published to Play Store yet, and where is the release upload keystore stored?
5. **Production migration / Redis parity:** `deploy/REPORT.md` was written when 24 migrations existed (there are now 37). Have the latest migrations (including `2026_12_11_*`) and `public/build` assets been deployed to `darkstorenepal.com`?
6. **Root clutter cleanup:** Can `browser_*.png`, `capture_screenshots.cjs`, `test_cart.cjs`, and `seed_city.php` be deleted from the repo root?
