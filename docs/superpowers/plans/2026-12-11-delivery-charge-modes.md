# Delivery Charge Modes Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A super admin can switch delivery charges system-wide between per-area fees and weight slabs, with per-city slab sets that fall back to system slabs.

**Architecture:** A new `DeliveryFeeCalculator` service owns the base-fee decision (area or weight). `PricingService` calls it before the existing free-delivery waiver. Mode and defaults live in `settings`. Slabs live in a new `delivery_weight_slabs` table, where a null `city_id` means system default. One super-admin Filament page edits all of it.

**Tech Stack:** Laravel 12, Filament 5, PHPUnit feature tests (`RefreshDatabase`, `CreatesOnboardingFixtures`).

**Spec:** `docs/superpowers/specs/2026-12-11-delivery-charge-modes-design.md`

## Global Constraints

- Setting keys: `delivery_charge_mode` (`area`|`weight`, default `area`), `delivery_default_weight_kg` (default `0.5`), `delivery_weight_overflow_per_kg` (default `0`).
- Slab match: the first slab, ordered by `max_kg` ascending, with `weight <= max_kg`. Above the top slab: `top.fee + ceil(weight - top.max_kg) * overflow`.
- Free delivery (existing matrix) overrides both modes. Placed orders are never recalculated.

## Review Focus

- Weight mode with no slabs anywhere → `city.default_delivery_fee`, never 0.
- A variant with `weight_kg` null or 0 → counts as the default weight.
- A city with its own slabs but `weight_overflow_per_kg` null → overflow 0 (it does not mix in the system value).
- Cart weight exactly equal to a slab's `max_kg` → that slab, not the next one.
- A non-super-admin staff member opening `/admin/delivery-charges` → 403.

---

### Task 1: Schema + calculator + pricing

**Files:**
- Create: `database/migrations/2026_12_11_000001_add_delivery_charge_modes.php` (table `delivery_weight_slabs`; `cities.weight_overflow_per_kg` decimal(10,2) nullable; `orders.delivery_charge_mode` string nullable, `orders.delivery_weight_kg` decimal(10,3) nullable)
- Create: `app/Models/DeliveryWeightSlab.php`, `app/Services/Delivery/DeliveryFeeCalculator.php`
- Modify: `app/Models/City.php` (fillable/cast `weight_overflow_per_kg`, `weightSlabs()` HasMany), `app/Services/Pricing/PricingService.php`, `app/Models/Order.php` (fillable)
- Test: `tests/Feature/Delivery/DeliveryChargeModeTest.php`

**Interfaces:**
- Produces: `DeliveryFeeCalculator::MODE_AREA = 'area'`, `MODE_WEIGHT = 'weight'`; `mode(): string`; `cartWeight(array $items): float`, where items are `['weight_kg' => ?float, 'quantity' => int]`; `calculate(City $city, ?DeliveryZone $zone, array $items): array{fee: float, mode: string, weight_kg: ?float}`.
- `PricingService::calculate()` now also returns `delivery_charge_mode` (string) and `cart_weight_kg` (float). Each `items[]` entry gains `weight_kg`.

- [ ] Write tests: `test_area_mode_uses_zone_fee_then_city_default`, `test_weight_mode_picks_city_slab`, `test_weight_mode_falls_back_to_system_slabs`, `test_missing_weight_uses_default_weight`, `test_weight_on_slab_boundary_uses_that_slab`, `test_overflow_above_top_slab`, `test_city_slabs_ignore_system_overflow`, `test_no_slabs_falls_back_to_city_default_fee`, `test_free_delivery_still_waives_weight_fee`, `test_order_records_mode_and_weight`
- [ ] Run → FAIL; implement; run → PASS.

### Task 2: Checkout + cart + API wiring

**Files:** Modify `app/Services/Checkout/CheckoutService.php` (save `delivery_charge_mode`, `delivery_weight_kg`), `app/Services/Cart/CartService.php` (`getDetailedCart` passes the logged-in customer's default address zone; the `validateCheckout` and `getDetailedCart` responses add `delivery_charge_mode` and `cart_weight_kg`; the empty-cart fee follows the calculator).
- [ ] Covered by `test_order_records_mode_and_weight`, plus the existing suite staying green.

### Task 3: Super-admin Delivery Charges page

**Files:** Create `app/Filament/Pages/DeliveryCharges.php` and `resources/views/filament/pages/delivery-charges.blade.php`. Modify `DeliveryZoneResource` (fee helper text) and `SettingResource` (exclude `delivery_*` keys from the list query).
- Form state `data`: `mode`, `default_weight_kg`, `scope` (`'system'` or a city id, live), `overflow_per_kg`, `slabs` (repeater of `max_kg`, `fee`, ordered). Changing `scope` reloads `slabs` and `overflow_per_kg`. `save()` validates that the `max_kg` values are strictly increasing and > 0, then replaces the slab set for that scope in a transaction.
- `canAccess(): bool` → `auth()->user()?->isSuperAdmin()`.
- [ ] Tests: `test_only_super_admin_can_open_delivery_charges`, `test_super_admin_saves_mode_and_city_slabs`, `test_rejects_non_increasing_slabs`.
