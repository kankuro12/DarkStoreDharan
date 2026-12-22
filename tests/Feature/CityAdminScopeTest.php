<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\LocationChangeStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Pages\DeliveryCharges;
use App\Filament\Resources\Cities\Pages\ManageCities;
use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Filament\Resources\DeliveryAgents\Pages\ManageDeliveryAgents;
use App\Filament\Resources\DeliveryZones\Pages\ManageDeliveryZones;
use App\Filament\Resources\FreeDeliveryRules\Pages\ManageFreeDeliveryRules;
use App\Filament\Resources\Inventories\Pages\ManageInventories;
use App\Filament\Resources\InventoryMovements\Pages\ListInventoryMovements;
use App\Filament\Resources\LocationChangeRequests\Pages\ManageLocationChangeRequests;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\PaymentAccounts\Pages\ManagePaymentAccounts;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\ReturnRequests\Pages\ManageReturnRequests;
use App\Filament\Resources\VendorPayouts\Pages\ManageVendorPayouts;
use App\Filament\Resources\Vendors\Pages\ManageVendors;
use App\Filament\Resources\Warehouses\Pages\ManageWarehouses;
use App\Filament\Resources\Warehouses\WarehouseResource;
use App\Models\City;
use App\Models\Coupon;
use App\Models\DeliveryAgent;
use App\Models\DeliveryWeightSlab;
use App\Models\DeliveryZone;
use App\Models\FreeDeliveryRule;
use App\Models\InventoryMovement;
use App\Models\LocationChangeRequest;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPayout;
use App\Models\Warehouse;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

class CityAdminScopeTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $dharan;

    private City $biratnagar;

    private Warehouse $dharanWarehouse;

    private Warehouse $biratnagarWarehouse;

    private User $cityAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->dharan = $this->makeCity('Dharan');
        $this->biratnagar = $this->makeCity('Biratnagar');
        $this->dharanWarehouse = $this->makeWarehouse($this->dharan, 'WH-DHN-01');
        $this->biratnagarWarehouse = $this->makeWarehouse($this->biratnagar, 'WH-BRT-01');
        $this->cityAdmin = User::factory()->cityAdmin($this->dharan)->create();
    }

    public function test_city_admin_sees_and_edits_only_own_city(): void
    {
        Livewire::actingAs($this->cityAdmin)
            ->test(ManageCities::class)
            ->assertCanSeeTableRecords([$this->dharan])
            ->assertCanNotSeeTableRecords([$this->biratnagar])
            ->assertActionHidden('create')
            ->assertTableActionHidden('delete', $this->dharan);
    }

    public function test_city_admin_warehouse_scoping_and_auto_link_on_create(): void
    {
        $sharedWarehouse = Warehouse::create([
            'name' => 'Shared Hub',
            'code' => 'WH-SHARED-01',
            'address' => 'Highway',
            'latitude' => 26.75,
            'longitude' => 87.28,
            'status' => 'active',
        ]);
        $sharedWarehouse->cities()->attach([$this->dharan->id => ['status' => 'active', 'priority' => 2], $this->biratnagar->id => ['status' => 'active', 'priority' => 2]]);

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageWarehouses::class)
            ->assertCanSeeTableRecords([$this->dharanWarehouse, $sharedWarehouse])
            ->assertCanNotSeeTableRecords([$this->biratnagarWarehouse])
            ->callAction('create', data: [
                'name' => 'Dharan East Hub',
                'code' => 'WH-DHN-02',
                'address' => 'East Street',
                'status' => 'active',
            ])
            ->assertHasNoActionErrors();

        $created = Warehouse::where('code', 'WH-DHN-02')->firstOrFail();
        $this->assertTrue($created->cities()->whereKey($this->dharan->id)->exists());

        $this->actingAs($this->cityAdmin);
        $this->assertFalse(WarehouseResource::canEdit($this->biratnagarWarehouse));
        $this->assertFalse(WarehouseResource::canDelete($sharedWarehouse));
        $this->assertTrue(WarehouseResource::canDelete($this->dharanWarehouse));
    }

    public function test_city_admin_orders_returns_inventory_and_ledger_are_scoped(): void
    {
        $dharanOrder = $this->makeOrder($this->dharan, $this->dharanWarehouse, 'ORD-DHN-1');
        $biratnagarOrder = $this->makeOrder($this->biratnagar, $this->biratnagarWarehouse, 'ORD-BRT-1');

        Livewire::actingAs($this->cityAdmin)
            ->test(ListOrders::class)
            ->assertCanSeeTableRecords([$dharanOrder])
            ->assertCanNotSeeTableRecords([$biratnagarOrder]);

        $this->actingAs($this->cityAdmin)
            ->get("/admin/orders/{$biratnagarOrder->id}")
            ->assertNotFound();

        $dharanReturn = ReturnRequest::create([
            'order_id' => $dharanOrder->id,
            'reason_code' => 'damaged',
            'refund_amount' => 100,
            'status' => 'requested',
        ]);
        $biratnagarReturn = ReturnRequest::create([
            'order_id' => $biratnagarOrder->id,
            'reason_code' => 'damaged',
            'refund_amount' => 100,
            'status' => 'requested',
        ]);

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageReturnRequests::class)
            ->assertCanSeeTableRecords([$dharanReturn])
            ->assertCanNotSeeTableRecords([$biratnagarReturn]);

        // Inventory switcher rejects switching to another city's warehouse.
        Livewire::actingAs($this->cityAdmin)
            ->test(ManageInventories::class)
            ->assertSet('warehouseId', $this->dharanWarehouse->id)
            ->set('warehouseId', $this->biratnagarWarehouse->id)
            ->assertSet('warehouseId', $this->dharanWarehouse->id);

        $dharanVariant = $this->makeSellableVariant($this->dharan, $this->dharanWarehouse);
        $biratnagarVariant = $this->makeSellableVariant($this->biratnagar, $this->biratnagarWarehouse);

        $dharanMove = InventoryMovement::create([
            'warehouse_id' => $this->dharanWarehouse->id,
            'product_variant_id' => $dharanVariant->id,
            'type' => 'opening',
            'quantity' => 5,
            'balance_after' => 5,
            'reason' => 'Init',
        ]);
        $biratnagarMove = InventoryMovement::create([
            'warehouse_id' => $this->biratnagarWarehouse->id,
            'product_variant_id' => $biratnagarVariant->id,
            'type' => 'opening',
            'quantity' => 5,
            'balance_after' => 5,
            'reason' => 'Init',
        ]);

        Livewire::actingAs($this->cityAdmin)
            ->test(ListInventoryMovements::class)
            ->assertCanSeeTableRecords([$dharanMove])
            ->assertCanNotSeeTableRecords([$biratnagarMove]);
    }

    public function test_city_admin_zones_partners_payouts_coupons_and_rules_are_scoped(): void
    {
        $dharanZone = DeliveryZone::create(['city_id' => $this->dharan->id, 'name' => 'Bhanuchowk', 'delivery_fee' => 40]);
        $brtZone = DeliveryZone::create(['city_id' => $this->biratnagar->id, 'name' => 'Jogbani', 'delivery_fee' => 50]);

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageDeliveryZones::class)
            ->assertCanSeeTableRecords([$dharanZone])
            ->assertCanNotSeeTableRecords([$brtZone]);

        $dharanRider = $this->makeRider($this->dharan, '9811111001');
        $brtRider = $this->makeRider($this->biratnagar, '9811111002');

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageDeliveryAgents::class)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$dharanRider])
            ->assertCanNotSeeTableRecords([$brtRider]);

        $dharanVendor = $this->makeVendor($this->dharan, '111111111', '9822222001');
        $brtVendor = $this->makeVendor($this->biratnagar, '222222222', '9822222002');

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageVendors::class)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$dharanVendor])
            ->assertCanNotSeeTableRecords([$brtVendor]);

        $dharanPayout = VendorPayout::create([
            'vendor_id' => $dharanVendor->id,
            'period_from' => today()->subDays(7),
            'period_to' => today(),
            'amount' => 500,
            'method' => 'bank',
            'reference' => 'DHN-REF-1',
            'paid_at' => today(),
            'recorded_by' => $this->cityAdmin->id,
        ]);
        $brtPayout = VendorPayout::create([
            'vendor_id' => $brtVendor->id,
            'period_from' => today()->subDays(7),
            'period_to' => today(),
            'amount' => 500,
            'method' => 'bank',
            'reference' => 'BRT-REF-1',
            'paid_at' => today(),
            'recorded_by' => $this->cityAdmin->id,
        ]);

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageVendorPayouts::class)
            ->assertCanSeeTableRecords([$dharanPayout])
            ->assertCanNotSeeTableRecords([$brtPayout]);

        $dharanCoupon = Coupon::create(['code' => 'DHN10', 'city_id' => $this->dharan->id, 'discount_type' => 'fixed', 'discount_value' => 10]);
        $brtCoupon = Coupon::create(['code' => 'BRT10', 'city_id' => $this->biratnagar->id, 'discount_type' => 'fixed', 'discount_value' => 10]);
        $globalCoupon = Coupon::create(['code' => 'ALL10', 'city_id' => null, 'discount_type' => 'fixed', 'discount_value' => 10]);

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageCoupons::class)
            ->assertCanSeeTableRecords([$dharanCoupon])
            ->assertCanNotSeeTableRecords([$brtCoupon, $globalCoupon]);

        $dharanRule = FreeDeliveryRule::create(['name' => 'DHN Free', 'city_id' => $this->dharan->id, 'min_subtotal' => 500, 'active' => true]);
        $brtRule = FreeDeliveryRule::create(['name' => 'BRT Free', 'city_id' => $this->biratnagar->id, 'min_subtotal' => 500, 'active' => true]);

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageFreeDeliveryRules::class)
            ->assertCanSeeTableRecords([$dharanRule])
            ->assertCanNotSeeTableRecords([$brtRule]);
    }

    public function test_city_admin_is_blocked_from_global_only_screens(): void
    {
        $this->actingAs($this->cityAdmin)->get('/admin/settings')->assertForbidden();
        $this->actingAs($this->cityAdmin)->get('/admin/popups')->assertForbidden();
        $this->actingAs($this->cityAdmin)->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($this->cityAdmin)->get('/admin/payment-settings')->assertForbidden();
    }

    public function test_city_admin_kyc_document_access_is_city_scoped(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('kyc/dhn.png', 'dhn');
        Storage::disk('local')->put('kyc/brt.png', 'brt');

        $dharanRider = $this->makeRider($this->dharan, '9833333001');
        $brtRider = $this->makeRider($this->biratnagar, '9833333002');

        $dharanDoc = $dharanRider->kycDocuments()->create([
            'type' => 'citizenship',
            'file_front' => 'kyc/dhn.png',
            'status' => 'pending',
        ]);
        $brtDoc = $brtRider->kycDocuments()->create([
            'type' => 'citizenship',
            'file_front' => 'kyc/brt.png',
            'status' => 'pending',
        ]);

        $this->actingAs($this->cityAdmin)->get("/admin/kyc-documents/{$dharanDoc->id}/front")->assertOk();
        $this->actingAs($this->cityAdmin)->get("/admin/kyc-documents/{$brtDoc->id}/front")->assertForbidden();
    }

    public function test_city_admin_payment_accounts_are_scoped_and_shared_accounts_are_read_only(): void
    {
        $dharanAccount = PaymentAccount::create([
            'type' => PaymentAccount::TYPE_BANK,
            'title' => 'Dharan Bank',
            'bank_name' => 'NIC Asia',
            'account_name' => 'DS Dharan',
            'account_number' => '111',
            'is_active' => true,
        ]);
        $dharanAccount->cities()->attach($this->dharan->id);

        $sharedAccount = PaymentAccount::create([
            'type' => PaymentAccount::TYPE_BANK,
            'title' => 'Shared Bank',
            'bank_name' => 'Nabil',
            'account_name' => 'DS All',
            'account_number' => '222',
            'is_active' => true,
        ]);
        $sharedAccount->cities()->attach([$this->dharan->id, $this->biratnagar->id]);

        $brtAccount = PaymentAccount::create([
            'type' => PaymentAccount::TYPE_BANK,
            'title' => 'BRT Bank',
            'bank_name' => 'Global',
            'account_name' => 'DS BRT',
            'account_number' => '333',
            'is_active' => true,
        ]);
        $brtAccount->cities()->attach($this->biratnagar->id);

        Livewire::actingAs($this->cityAdmin)
            ->test(ManagePaymentAccounts::class)
            ->assertCanSeeTableRecords([$dharanAccount, $sharedAccount])
            ->assertCanNotSeeTableRecords([$brtAccount])
            ->assertActionHidden('paymentMode')
            ->assertTableActionVisible('edit', $dharanAccount)
            ->assertTableActionHidden('edit', $sharedAccount)
            ->assertTableActionHidden('delete', $sharedAccount)
            ->callAction('create', data: [
                'type' => PaymentAccount::TYPE_BANK,
                'title' => 'Dharan Local Bank',
                'bank_name' => 'Sanima',
                'account_name' => 'DS Local',
                'account_number' => '444',
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $created = PaymentAccount::where('title', 'Dharan Local Bank')->firstOrFail();
        $this->assertSame([$this->dharan->id], $created->cities()->pluck('cities.id')->all());
    }

    public function test_city_admin_delivery_charges_saves_own_slabs_without_changing_global_mode(): void
    {
        Setting::updateOrCreate(['key' => 'delivery_charge_mode'], ['value' => 'area', 'type' => 'text', 'group' => 'delivery']);
        Setting::updateOrCreate(['key' => 'delivery_default_weight_kg'], ['value' => '0.5', 'type' => 'text', 'group' => 'delivery']);
        DeliveryWeightSlab::create(['city_id' => $this->biratnagar->id, 'max_kg' => 5, 'fee' => 99]);

        // Forged scope targeting another city is rejected.
        Livewire::actingAs($this->cityAdmin)
            ->test(DeliveryCharges::class)
            ->set('data.scope', (string) $this->biratnagar->id)
            ->set('data.overflow_per_kg', 99)
            ->call('save')
            ->assertHasFormErrors(['scope']);

        $this->assertSame([5.0], DeliveryWeightSlab::where('city_id', $this->biratnagar->id)->pluck('max_kg')->map(fn ($v) => (float) $v)->all());

        // Saving own city's slabs succeeds and never mutates global mode/default weight.
        Livewire::actingAs($this->cityAdmin)
            ->test(DeliveryCharges::class)
            ->assertSet('data.scope', (string) $this->dharan->id)
            ->set('data.mode', 'weight')
            ->set('data.default_weight_kg', 2)
            ->set('data.overflow_per_kg', 15)
            ->set('data.slabs', [['max_kg' => 3, 'fee' => 60]])
            ->call('save')
            ->assertHasNoFormErrors();

        // Global settings untouched.
        $this->assertSame('area', Setting::get('delivery_charge_mode'));
        $this->assertEquals(0.5, (float) Setting::get('delivery_default_weight_kg'));

        // Own city saved.
        $this->assertEquals(15.0, (float) $this->dharan->fresh()->weight_overflow_per_kg);
        $this->assertSame([3.0], DeliveryWeightSlab::where('city_id', $this->dharan->id)->pluck('max_kg')->map(fn ($v) => (float) $v)->all());

        // Other city untouched.
        $this->assertSame([5.0], DeliveryWeightSlab::where('city_id', $this->biratnagar->id)->pluck('max_kg')->map(fn ($v) => (float) $v)->all());
    }

    public function test_city_admin_can_review_only_own_city_vendor_products(): void
    {
        $dharanVendor = $this->makeVendor($this->dharan, '333333333', '9844444001');
        $brtVendor = $this->makeVendor($this->biratnagar, '444444444', '9844444002');

        $dharanProduct = Product::create([
            'name' => 'Dharan Honey',
            'slug' => 'dharan-honey',
            'vendor_id' => $dharanVendor->id,
            'status' => 'pending_review',
        ]);
        $brtProduct = Product::create([
            'name' => 'Biratnagar Rice',
            'slug' => 'biratnagar-rice',
            'vendor_id' => $brtVendor->id,
            'status' => 'pending_review',
        ]);

        Livewire::actingAs($this->cityAdmin)
            ->test(ListProducts::class)
            ->assertCanSeeTableRecords([$dharanProduct, $brtProduct])
            ->assertTableActionVisible('approveSubmission', $dharanProduct)
            ->assertTableActionHidden('approveSubmission', $brtProduct)
            ->assertTableActionVisible('rejectSubmission', $dharanProduct)
            ->assertTableActionHidden('rejectSubmission', $brtProduct);
    }

    public function test_city_admin_cannot_approve_cross_city_location_change_request(): void
    {
        $dharanRider = $this->makeRider($this->dharan, '9855555001');

        $crossCityRequest = new LocationChangeRequest([
            'current' => ['city_id' => $this->dharan->id],
            'proposed' => ['city_id' => $this->biratnagar->id],
            'reason' => 'Moving cities',
            'status' => LocationChangeStatus::Pending,
        ]);
        $crossCityRequest->requestable()->associate($dharanRider);
        $crossCityRequest->save();

        Livewire::actingAs($this->cityAdmin)
            ->test(ManageLocationChangeRequests::class)
            ->assertCanSeeTableRecords([$crossCityRequest])
            ->assertTableActionHidden('approve', $crossCityRequest)
            ->assertTableActionVisible('reject', $crossCityRequest);
    }

    private function makeOrder(City $city, Warehouse $warehouse, string $number): Order
    {
        return Order::create([
            'order_number' => $number,
            'city_id' => $city->id,
            'warehouse_id' => $warehouse->id,
            'subtotal' => 100,
            'grand_total' => 140,
            'payment_method' => PaymentMethod::Cod,
            'order_status' => OrderStatus::Processing,
            'payment_status' => PaymentStatus::Unpaid,
            'delivery_status' => DeliveryStatus::Pending,
            'placed_at' => now(),
        ]);
    }

    private function makeRider(City $city, string $phone): DeliveryAgent
    {
        return DeliveryAgent::create([
            'name' => "Rider {$phone}",
            'phone' => $phone,
            'email' => "rider-{$phone}@test.np",
            'password' => 'secret-pass-123',
            'city_id' => $city->id,
        ]);
    }

    private function makeVendor(City $city, string $pan, string $phone): Vendor
    {
        return Vendor::create([
            'legal_name' => "Vendor {$pan}",
            'business_type' => 'sole_proprietorship',
            'pan_number' => $pan,
            'phone' => $phone,
            'email' => "vendor-{$pan}@test.np",
            'password' => 'secret-pass-123',
            'city_id' => $city->id,
        ]);
    }
}
