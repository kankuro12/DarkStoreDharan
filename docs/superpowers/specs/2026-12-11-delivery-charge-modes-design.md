# Delivery charge modes — design

Date: 2026-12-11

## Intent

A super admin picks one of two ways to charge for delivery, for the whole system:

- **Per area**: each delivery area (chowk/ward = `DeliveryZone`) has its own flat charge. This is how it works today.
- **Weight based**: every product variant has a weight. The cart's total weight is matched against weight slabs, which give the charge. Each city can have its own slabs. A city with none uses the system-wide slabs.

## Goals

- One system-wide switch between the two modes, which only a super admin can change.
- Weight slabs: a system default set, plus an optional set for each city.
- The cart, checkout, web, API and mobile all show the same fee for the same cart and address.

## Non-goals

- Mixing the modes (an area fee plus a weight fee).
- Choosing a mode per city. The mode is system-wide; only the slabs vary by city.
- Changing free-delivery rules. They still waive the fee in both modes.

## Anti-goals

- The switch must not change orders already placed.
- A cart must never be charged nothing just because something is set up wrong. When nothing applies, fall back to a known fee.

## Approaches considered

- **A. One slab table for the whole system.** The simplest option, but every city pays the same weight prices.
- **B. Slabs per city, falling back to system slabs. ← picked by the user.** More flexible: Dharan and Itahari can price differently.
- **C. Slabs stored as text in Settings.** Rejected: the slabs can't be checked properly, and the approach doesn't grow.

## Design

### Data

- **Settings** (existing key/value `settings` table, group `delivery`):
  - `delivery_charge_mode`: `area` (default) or `weight`
  - `delivery_default_weight_kg`: default `0.5`. Used for any variant whose `weight_kg` is empty.
  - `delivery_weight_overflow_per_kg`: the system-wide charge for each kg above the top slab (default `0`)
- **New table `delivery_weight_slabs`**: `id`, `city_id` (nullable; null means system default), `max_kg` decimal(8,3), `fee` decimal(10,2), timestamps. Unique on (`city_id`, `max_kg`).
  - A slab is entered only as "up to X kg → Rs Y". Its lower bound is the previous slab's `max_kg` (or 0), so slabs can't overlap or leave gaps.
- **`cities.weight_overflow_per_kg`**: decimal, nullable. Used only when the city has its own slabs.
- **`orders.delivery_charge_mode`** (string, nullable) and **`orders.delivery_weight_kg`** (decimal, nullable) record how each order's fee was worked out.
- Product weight: the existing `product_variants.weight_kg`. No new field is needed.

### Calculation (in `PricingService`, through a new `DeliveryFeeCalculator`)

1. If free delivery applies (existing matrix), the fee is 0. Same as today.
2. **Area mode**: the zone's `delivery_fee` if the address has a zone, otherwise `city.default_delivery_fee`. Same as today.
3. **Weight mode**:
   - Cart weight = Σ (variant `weight_kg` or the default weight) × quantity.
   - Slab set = the city's slabs if it has any, otherwise the system slabs (city_id null).
   - Pick the first slab, sorted by `max_kg`, where weight ≤ `max_kg`, and use its fee.
   - Above the top slab: top fee + ceil(weight − top `max_kg`) × overflow rate. The overflow rate is the city's own if it uses city slabs, otherwise the system setting.
   - No slabs anywhere: fall back to `city.default_delivery_fee`.
   - The zone still controls which areas are served, the minimum order, the ETA and COD. Only its fee is ignored.
4. `PricingService::calculate()` also returns `delivery_charge_mode` and `cart_weight_kg`.

### Admin (Filament)

- New page **Delivery Charges**, which only a super admin can see or open (`canAccess` → `isSuperAdmin()`):
  - Mode: radio, Per area / Weight based.
  - Default product weight (kg).
  - **Slabs for:** a select with "System default" plus every city. Changing it loads that set into a repeater (Up to kg, Fee). There is also an overflow per-kg field (the system setting, or the city column). Saving replaces that set.
  - A note that lists which cities have their own slabs.
  - A warning when weight mode is on but no system slabs exist.
- The Delivery Zones screen labels its fee "used only in Per-area mode".
- The setting keys are hidden from the raw Settings list, so they are only edited on this page.

### Cart / checkout / API

- The cart quote passes the customer's default address zone when there is one, so the cart and checkout agree in area mode. In weight mode the address doesn't change the fee.
- The web checkout and the mobile/API quote and order endpoints already go through `PricingService`, so they pick this up. The responses add `delivery_charge_mode` and `cart_weight_kg`. Mobile shows the weight next to the fee when the mode is weight; that's an optional, small change.
- The checkout saves `delivery_charge_mode` and `delivery_weight_kg` on the order.

### Tests

Feature tests for `DeliveryFeeCalculator`/`PricingService`:
- area mode with and without a zone
- weight mode: city slabs, falling back to system slabs, the default weight for a missing weight, overflow above the top slab, no slabs at all, free delivery overriding the fee
- the admin page can't be opened by anyone except a super admin

## Calls made by Claude (please check)

- Slabs are entered as "up to X kg" only, so overlaps and gaps can't happen.
- A cart heavier than the top slab pays the top fee plus a per-kg overflow charge, rounded up to whole kg.
- A city that has its own slabs uses its own overflow rate. It doesn't mix in system values.
- Default weight for products with no weight: 0.5 kg, which the admin can change.
- City slabs are edited on the same Delivery Charges page, not on the City form.
