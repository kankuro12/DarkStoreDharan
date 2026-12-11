<?php

namespace Tests\Feature\Delivery;

use App\Enums\UserRole;
use App\Filament\Pages\DeliveryCharges;
use App\Models\City;
use App\Models\Customer;
use App\Models\DeliveryWeightSlab;
use App\Models\DeliveryZone;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\Checkout\CheckoutService;
use App\Services\Pricing\PricingService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

class DeliveryChargeModeTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $city;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->city = $this->makeCity();
        // No free-delivery threshold so the base fee is visible.
        $this->city->update(['free_delivery_minimum' => null]);
        $this->variant = $this->makeSellableVariant($this->city, $this->makeWarehouse($this->city));
        $this->variant->update(['weight_kg' => 1.5]);
    }

    private function weightMode(): void
    {
        Setting::updateOrCreate(['key' => 'delivery_charge_mode'], ['value' => 'weight', 'type' => 'text', 'group' => 'delivery']);
    }

    private function slab(?int $cityId, float $maxKg, float $fee): void
    {
        DeliveryWeightSlab::create(['city_id' => $cityId, 'max_kg' => $maxKg, 'fee' => $fee]);
    }

    private function quote(int $qty, ?int $zoneId = null): array
    {
        return app(PricingService::class)->calculate($this->city->id, [['variant_id' => $this->variant->id, 'quantity' => $qty]], null, $zoneId);
    }

    public function test_area_mode_uses_zone_fee_then_city_default(): void
    {
        $zone = DeliveryZone::create(['city_id' => $this->city->id, 'name' => 'Bhanuchowk', 'delivery_fee' => 30]);

        $this->assertSame(30.0, $this->quote(1, $zone->id)['delivery_fee']);
        $this->assertSame(40.0, $this->quote(1)['delivery_fee']);
        $this->assertSame('area', $this->quote(1)['delivery_charge_mode']);
    }

    public function test_weight_mode_picks_city_slab_and_ignores_zone_fee(): void
    {
        $this->weightMode();
        $this->slab($this->city->id, 2, 50);
        $this->slab($this->city->id, 5, 80);
        $zone = DeliveryZone::create(['city_id' => $this->city->id, 'name' => 'Bhanuchowk', 'delivery_fee' => 30]);

        $quote = $this->quote(2, $zone->id); // 3 kg

        $this->assertSame(80.0, $quote['delivery_fee']);
        $this->assertSame('weight', $quote['delivery_charge_mode']);
        $this->assertSame(3.0, $quote['cart_weight_kg']);
    }

    public function test_weight_mode_falls_back_to_system_slabs(): void
    {
        $this->weightMode();
        $this->slab(null, 2, 45);
        $other = $this->makeCity('Itahari');
        $this->slab($other->id, 2, 99);

        $this->assertSame(45.0, $this->quote(1)['delivery_fee']);
    }

    public function test_missing_weight_uses_default_weight(): void
    {
        $this->weightMode();
        Setting::create(['key' => 'delivery_default_weight_kg', 'value' => '2.5', 'group' => 'delivery']);
        $this->slab(null, 2, 50);
        $this->slab(null, 5, 80);

        $this->variant->update(['weight_kg' => null]);
        $this->assertSame(80.0, $this->quote(1)['delivery_fee']);

        $this->variant->update(['weight_kg' => 0]);
        $this->assertSame(80.0, $this->quote(1)['delivery_fee']);
    }

    public function test_weight_on_slab_boundary_uses_that_slab(): void
    {
        $this->weightMode();
        $this->slab(null, 3, 50);
        $this->slab(null, 5, 80);

        $this->assertSame(50.0, $this->quote(2)['delivery_fee']); // exactly 3 kg
    }

    public function test_overflow_above_top_slab(): void
    {
        $this->weightMode();
        Setting::create(['key' => 'delivery_weight_overflow_per_kg', 'value' => '15', 'group' => 'delivery']);
        $this->slab(null, 5, 120);

        // 7.5 kg → 2.5 kg over → ceil = 3 → 120 + 45
        $this->assertSame(165.0, $this->quote(5)['delivery_fee']);
    }

    public function test_city_slabs_ignore_system_overflow(): void
    {
        $this->weightMode();
        Setting::create(['key' => 'delivery_weight_overflow_per_kg', 'value' => '15', 'group' => 'delivery']);
        $this->slab($this->city->id, 5, 120);

        $this->assertSame(120.0, $this->quote(5)['delivery_fee']);

        $this->city->update(['weight_overflow_per_kg' => 10]);
        $this->assertSame(150.0, $this->quote(5)['delivery_fee']);
    }

    public function test_no_slabs_falls_back_to_city_default_fee(): void
    {
        $this->weightMode();

        $this->assertSame(40.0, $this->quote(1)['delivery_fee']);
    }

    public function test_free_delivery_still_waives_weight_fee(): void
    {
        $this->weightMode();
        $this->slab(null, 50, 200);
        $this->city->update(['free_delivery_minimum' => 400]);

        $quote = $this->quote(1);

        $this->assertSame(0.0, $quote['delivery_fee']);
        $this->assertTrue($quote['free_delivery_applied']);
    }

    public function test_order_records_mode_and_weight(): void
    {
        $this->weightMode();
        $this->slab($this->city->id, 5, 80);
        $zone = DeliveryZone::create(['city_id' => $this->city->id, 'name' => 'Bhanuchowk', 'delivery_fee' => 30]);
        $customer = Customer::create(['name' => 'Aayush', 'email' => 'aayush@example.com', 'password' => 'secret-pass-123']);

        $order = app(CheckoutService::class)->placeOrder([
            'city_id' => $this->city->id,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 2]],
            'payment_method' => 'cod',
            'address' => ['full_name' => 'Aayush', 'phone' => '9800000001', 'street' => 'House 4', 'delivery_zone_id' => $zone->id],
        ], $customer);

        $this->assertSame('80.00', (string) $order->delivery_fee);
        $this->assertSame('weight', $order->delivery_charge_mode);
        $this->assertEquals(3.0, (float) $order->delivery_weight_kg);
    }

    public function test_only_super_admin_can_open_delivery_charges(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::Finance]))
            ->get('/admin/delivery-charges')->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => UserRole::SuperAdmin]))
            ->get('/admin/delivery-charges')->assertOk()->assertSee('Weight slabs');
    }

    public function test_super_admin_saves_mode_and_city_slabs(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($this->makeStaff(UserRole::SuperAdmin))
            ->test(DeliveryCharges::class)
            ->fillForm(['mode' => 'weight', 'default_weight_kg' => 1])
            ->fillForm(['scope' => (string) $this->city->id])
            ->fillForm([
                'overflow_per_kg' => 12,
                'slabs' => [['max_kg' => 2, 'fee' => 50], ['max_kg' => 5, 'fee' => 80]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('weight', Setting::get('delivery_charge_mode'));
        $this->assertEquals(1.0, (float) Setting::get('delivery_default_weight_kg'));
        $this->assertSame([2.0, 5.0], DeliveryWeightSlab::where('city_id', $this->city->id)->orderBy('max_kg')->pluck('max_kg')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(0, DeliveryWeightSlab::whereNull('city_id')->count());
        $this->assertEquals(12.0, (float) $this->city->fresh()->weight_overflow_per_kg);
    }

    public function test_rejects_non_increasing_slabs(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($this->makeStaff(UserRole::SuperAdmin))
            ->test(DeliveryCharges::class)
            ->fillForm(['slabs' => [['max_kg' => 5, 'fee' => 80], ['max_kg' => 5, 'fee' => 90]]])
            ->call('save')
            ->assertHasFormErrors(['slabs']);

        $this->assertSame(0, DeliveryWeightSlab::count());
    }
}
