<?php

namespace Tests\Feature\Api;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\VerificationStatus;
use App\Models\Address;
use App\Models\Category;
use App\Models\City;
use App\Models\DeliveryAgent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Vendor;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

/** The vendor and rider app APIs (routes/api.php, /api/vendor/* and /api/rider/*). */
class PartnerAppApiTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $city;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->city = $this->makeCity();
        $this->warehouse = $this->makeWarehouse($this->city);
    }

    private function approvedRider(array $attributes = []): DeliveryAgent
    {
        return $this->makeRider(array_merge([
            'city_id' => $this->city->id,
            'phone' => '9812000001',
            'verification_status' => VerificationStatus::Approved,
            'training_completed_at' => now(),
        ], $attributes));
    }

    private function token(string $kind, string $login, string $password): string
    {
        return $this->postJson("/api/$kind/login", ['login' => $login, 'password' => $password])
            ->assertOk()
            ->json('token');
    }

    private function riderToken(DeliveryAgent $rider): string
    {
        return $this->token('rider', $rider->phone, 'rider-secret');
    }

    private function openOffer(): Order
    {
        $order = $this->makeOrderFor(null, $this->warehouse, DeliveryStatus::Pending, $this->city->id);
        $address = Address::create([
            'city_id' => $this->city->id,
            'full_name' => 'Sita Customer',
            'phone' => '9841000111',
            'area' => 'Bhanuchowk',
            'street' => 'Ward 4 lane',
        ]);
        $order->update(['offer_opened_at' => now(), 'address_id' => $address->id]);

        return $order;
    }

    // ---------------- Rider ----------------

    public function test_rider_signs_in_with_phone_and_gets_a_token(): void
    {
        $rider = $this->approvedRider();

        $this->postJson('/api/rider/login', ['login' => '+977-9812000001', 'password' => 'rider-secret'])
            ->assertOk()
            ->assertJsonPath('rider.id', $rider->id)
            ->assertJsonPath('rider.approved', true)
            ->assertJsonStructure(['token']);
    }

    public function test_wrong_password_and_deactivated_riders_are_refused(): void
    {
        $this->approvedRider();
        $this->postJson('/api/rider/login', ['login' => '9812000001', 'password' => 'nope'])->assertStatus(422)->assertJsonValidationErrors('login');

        $this->approvedRider(['phone' => '9812000002', 'status' => 'inactive']);
        $this->postJson('/api/rider/login', ['login' => '9812000002', 'password' => 'rider-secret'])->assertStatus(422);
    }

    public function test_rider_sees_offer_without_customer_details_accepts_and_completes_it_in_order(): void
    {
        $token = $this->riderToken($this->approvedRider());
        $order = $this->openOffer();
        $auth = ['Authorization' => "Bearer $token"];

        $offers = $this->getJson('/api/rider/offers', $auth)->assertOk()->assertJsonPath('offers.0.id', $order->id);
        $this->assertStringNotContainsString('Sita Customer', $offers->getContent());
        $this->assertStringNotContainsString('9841000111', $offers->getContent());

        $this->postJson("/api/rider/offers/{$order->id}/accept", [], $auth)
            ->assertOk()
            ->assertJsonPath('order.customer.name', 'Sita Customer')
            ->assertJsonPath('order.next_steps', ['picked_up']);

        // Cannot skip straight to delivered.
        $this->postJson("/api/rider/deliveries/{$order->id}/delivered", [], $auth)->assertStatus(409);

        $this->postJson("/api/rider/deliveries/{$order->id}/picked-up", [], $auth)->assertOk();
        $this->postJson("/api/rider/deliveries/{$order->id}/out-for-delivery", [], $auth)
            ->assertOk()->assertJsonPath('order.next_steps', ['delivered', 'failed']);
        $this->postJson("/api/rider/deliveries/{$order->id}/delivered", [], $auth)->assertOk();

        $order->refresh();
        $this->assertSame(DeliveryStatus::Delivered, $order->delivery_status);
        $this->assertSame(OrderStatus::Delivered, $order->order_status);
        $this->getJson('/api/rider/history', $auth)->assertOk()->assertJsonPath('orders.0.id', $order->id);
    }

    public function test_rider_cannot_move_another_riders_order(): void
    {
        $other = $this->approvedRider(['phone' => '9812000009']);
        $order = $this->makeOrderFor($other, $this->warehouse, DeliveryStatus::OutForDelivery);
        $token = $this->riderToken($this->approvedRider());

        $this->postJson("/api/rider/deliveries/{$order->id}/delivered", [], ['Authorization' => "Bearer $token"])->assertStatus(409);
        $this->assertSame(DeliveryStatus::OutForDelivery, $order->fresh()->delivery_status);
    }

    public function test_rider_cannot_go_offline_with_open_deliveries(): void
    {
        $rider = $this->approvedRider();
        $this->makeOrderFor($rider, $this->warehouse, DeliveryStatus::Assigned);
        $token = $this->riderToken($rider);

        $this->postJson('/api/rider/availability', ['online' => false], ['Authorization' => "Bearer $token"])->assertStatus(422);
        $this->assertSame('available', $rider->fresh()->availability);
    }

    public function test_unapproved_rider_can_sign_in_but_not_see_offers(): void
    {
        $rider = $this->makeRider(['city_id' => $this->city->id, 'phone' => '9812000003']);
        $token = $this->riderToken($rider);

        $this->getJson('/api/rider/me', ['Authorization' => "Bearer $token"])->assertOk()->assertJsonPath('rider.approved', false);
        $this->getJson('/api/rider/offers', ['Authorization' => "Bearer $token"])->assertForbidden()->assertJsonPath('code', 'not_approved');
    }

    // ---------------- Vendor ----------------

    private function approvedVendor(): Vendor
    {
        return $this->makeVendor(['city_id' => $this->city->id, 'phone' => '9800000001', 'verification_status' => VerificationStatus::Approved]);
    }

    private function vendorAuth(Vendor $vendor): array
    {
        return ['Authorization' => 'Bearer '.$this->token('vendor', $vendor->email, 'vendor-secret')];
    }

    private function productPayload(array $overrides = []): array
    {
        $category = Category::firstOrCreate(['slug' => 'tea'], ['name' => 'Tea', 'status' => 'active']);

        return array_merge([
            'name' => 'Ilam Green Tea',
            'category_id' => $category->id,
            'description' => 'First flush',
            'variants' => [['name' => '250g', 'sku' => 'ILAM-250', 'supply_price' => 180]],
        ], $overrides);
    }

    public function test_rider_token_cannot_use_the_vendor_api(): void
    {
        $token = $this->riderToken($this->approvedRider());

        $this->getJson('/api/vendor/products', ['Authorization' => "Bearer $token"])->assertUnauthorized();
    }

    public function test_vendor_submits_a_product_for_review_with_supply_price(): void
    {
        $vendor = $this->approvedVendor();
        $auth = $this->vendorAuth($vendor);

        $id = $this->postJson('/api/vendor/products', $this->productPayload(), $auth)
            ->assertCreated()
            ->assertJsonPath('product.status', 'pending_review')
            ->assertJsonPath('product.variants.0.supply_price', 180)
            ->json('product.id');

        $product = Product::findOrFail($id);
        $this->assertSame($vendor->id, $product->vendor_id);
        $this->assertEquals(180, $product->variants()->first()->price); // starts at cost until staff price it
        $this->getJson('/api/vendor/products', $auth)->assertOk()->assertJsonPath('products.0.status_label', 'In review');
    }

    public function test_vendor_edits_a_product_in_review_but_not_a_live_one(): void
    {
        $vendor = $this->approvedVendor();
        $auth = $this->vendorAuth($vendor);
        $id = $this->postJson('/api/vendor/products', $this->productPayload(), $auth)->json('product.id');
        $variantId = Product::find($id)->variants()->first()->id;

        $this->putJson("/api/vendor/products/$id", $this->productPayload([
            'name' => 'Ilam Green Tea Premium',
            'variants' => [
                ['id' => $variantId, 'name' => '250g', 'sku' => 'ILAM-250', 'supply_price' => 190],
                ['name' => '500g', 'sku' => 'ILAM-500', 'supply_price' => 350],
            ],
        ]), $auth)->assertOk()->assertJsonCount(2, 'product.variants');

        $this->assertEquals(190, Product::find($id)->variants()->whereKey($variantId)->value('supply_price'));

        Product::whereKey($id)->update(['status' => 'active']);
        $this->putJson("/api/vendor/products/$id", $this->productPayload(), $auth)->assertForbidden();
    }

    public function test_vendor_cannot_reuse_another_products_sku_or_see_others_products(): void
    {
        $vendor = $this->approvedVendor();
        $other = $this->makeVendor(['city_id' => $this->city->id, 'verification_status' => VerificationStatus::Approved]);
        $theirs = $this->makeSellableVariant($this->city, $this->warehouse, $other, 'Their Honey');
        $auth = $this->vendorAuth($vendor);

        $this->postJson('/api/vendor/products', $this->productPayload([
            'variants' => [['name' => '1kg', 'sku' => $theirs->sku, 'supply_price' => 100]],
        ]), $auth)->assertStatus(422)->assertJsonValidationErrors('variants.0.sku');

        $this->getJson("/api/vendor/products/{$theirs->product_id}", $auth)->assertNotFound();
    }

    public function test_vendor_dashboard_and_sales_show_stock_and_settlement_without_customer_data(): void
    {
        $vendor = $this->approvedVendor();
        $variant = $this->makeSellableVariant($this->city, $this->warehouse, $vendor, 'Organic Honey 500g', 300);
        $address = Address::create(['city_id' => $this->city->id, 'full_name' => 'Secret Customer', 'phone' => '9841999888', 'area' => 'Hidden Tole', 'street' => 'Private St']);
        $order = $this->makeOrderFor(null, $this->warehouse, DeliveryStatus::Delivered, $this->city->id);
        $order->update(['order_status' => OrderStatus::Delivered, 'delivered_at' => now(), 'address_id' => $address->id]);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $variant->product_id, 'variant_id' => $variant->id, 'vendor_id' => $vendor->id,
            'unit_supply_price' => 300, 'product_name' => 'Organic Honey 500g', 'sku' => $variant->sku, 'quantity' => 2, 'unit_price' => 450, 'total' => 900,
        ]);
        $auth = $this->vendorAuth($vendor);

        $this->getJson('/api/vendor/dashboard', $auth)->assertOk()
            ->assertJsonPath('stock.0.available', 10)
            ->assertJsonPath('month.payable', 600);

        $sales = $this->getJson('/api/vendor/sales', $auth)->assertOk()->assertJsonPath('payable', 600);
        $this->assertStringNotContainsString('Secret Customer', $sales->getContent());
        $this->assertStringNotContainsString($order->order_number, $sales->getContent());
    }

    public function test_unapproved_vendor_is_kept_to_their_profile(): void
    {
        $vendor = $this->makeVendor(['city_id' => $this->city->id]);
        $auth = $this->vendorAuth($vendor);

        $this->getJson('/api/vendor/me', $auth)->assertOk()->assertJsonPath('vendor.approved', false);
        $this->getJson('/api/vendor/products', $auth)->assertForbidden();
    }

    // ---------------- Sign-up ----------------

    public function test_rider_signs_up_in_the_app_with_a_texted_code_and_lands_in_verification(): void
    {
        config(['otp.test_mode' => true, 'otp.test_code' => '123456']);

        $this->getJson('/api/rider/signup/options')->assertOk()
            ->assertJsonPath('cities.0.id', $this->city->id)
            ->assertJsonFragment(['value' => 'motorcycle']);

        $this->postJson('/api/rider/signup/code', ['phone' => '9861234567'])->assertOk();

        $body = [
            'name' => 'Hari Tamang', 'phone' => '9861234567', 'otp_code' => '000000',
            'password' => 'Secret-pass-1', 'password_confirmation' => 'Secret-pass-1',
            'city_id' => $this->city->id, 'vehicle_type' => 'scooter',
        ];
        $this->postJson('/api/rider/signup', $body)->assertStatus(422)->assertJsonValidationErrors('otp_code');

        $this->postJson('/api/rider/signup/code', ['phone' => '9861234567']); // throttled resend is fine: the first code still works
        $token = $this->postJson('/api/rider/signup', [...$body, 'otp_code' => '123456'])
            ->assertCreated()
            ->assertJsonPath('rider.verification_status', 'draft')
            ->assertJsonPath('rider.approved', false)
            ->json('token');

        $rider = DeliveryAgent::where('phone', '9861234567')->firstOrFail();
        $this->assertNotNull($rider->phone_verified_at);
        $this->assertSame('offline', $rider->availability);
        $this->getJson('/api/rider/offers', ['Authorization' => "Bearer $token"])->assertForbidden();
    }

    public function test_signup_code_refuses_bad_and_taken_numbers(): void
    {
        $this->approvedRider();

        $this->postJson('/api/rider/signup/code', ['phone' => '12345'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson('/api/rider/signup/code', ['phone' => '9812000001'])->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_vendor_signs_up_in_the_app(): void
    {
        config(['otp.test_mode' => true, 'otp.test_code' => '123456']);
        $this->getJson('/api/vendor/signup/options')->assertOk()->assertJsonFragment(['value' => 'private_limited']);
        $this->postJson('/api/vendor/signup/code', ['phone' => '9851112233'])->assertOk();

        $body = [
            'legal_name' => 'Koshi Agro Pvt. Ltd.', 'business_type' => 'private_limited', 'pan_number' => '12345',
            'phone' => '9851112233', 'otp_code' => '123456', 'email' => 'koshi@agro.test',
            'password' => 'Secret-pass-1', 'password_confirmation' => 'Secret-pass-1', 'city_id' => $this->city->id,
        ];
        $this->postJson('/api/vendor/signup', $body)->assertStatus(422)->assertJsonValidationErrors('pan_number');

        $this->postJson('/api/vendor/signup', [...$body, 'pan_number' => '612345678'])
            ->assertCreated()
            ->assertJsonPath('vendor.verification_status', 'draft')
            ->assertJsonStructure(['token']);

        $this->assertDatabaseHas('vendors', ['email' => 'koshi@agro.test', 'phone' => '9851112233', 'pan_number' => '612345678']);
    }
}
