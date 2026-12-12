<?php

namespace Tests\Feature\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Exceptions\CartValidationException;
use App\Filament\Pages\PaymentSettings;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\City;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\Checkout\CheckoutService;
use App\Services\Inventory\StockReservationService;
use App\Services\Payment\PaymentModeService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

class PaymentModeTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $city;

    private ProductVariant $variant;

    private DeliveryZone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->city = $this->makeCity();
        $this->variant = $this->makeSellableVariant($this->city, $this->makeWarehouse($this->city));
        $this->zone = DeliveryZone::create(['city_id' => $this->city->id, 'name' => 'Bhanuchowk', 'delivery_fee' => 30]);
    }

    private function postpayment(): void
    {
        Setting::updateOrCreate(['key' => PaymentModeService::SETTING], ['value' => PaymentModeService::POSTPAYMENT, 'group' => 'payment']);
    }

    private function placeOrder(string $method = 'cod'): Order
    {
        $customer = Customer::create(['name' => 'Aayush', 'email' => uniqid().'@example.com', 'password' => 'secret-pass-123']);

        return app(CheckoutService::class)->placeOrder([
            'city_id' => $this->city->id,
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
            'payment_method' => $method,
            'address' => ['full_name' => 'Aayush', 'phone' => '9800000001', 'street' => 'House 4', 'delivery_zone_id' => $this->zone->id],
        ], $customer);
    }

    private function account(array $attributes = [], array $cityIds = []): PaymentAccount
    {
        $account = PaymentAccount::create(array_merge(['type' => 'bank', 'title' => 'NIC Asia', 'bank_name' => 'NIC Asia Bank', 'account_name' => 'DarkStore Pvt Ltd', 'account_number' => '0123456789'], $attributes));
        $account->cities()->sync($cityIds);

        return $account;
    }

    public function test_prepayment_is_the_default_and_keeps_current_checkout(): void
    {
        $order = $this->placeOrder('cod');

        $this->assertSame(PaymentMethod::Cod, $order->payment_method);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertNull(app(PaymentModeService::class)->instructionsFor($order));
    }

    public function test_prepayment_rejects_pay_after_ordering(): void
    {
        $this->expectException(CartValidationException::class);

        $this->placeOrder('manual_transfer');
    }

    public function test_postpayment_holds_the_order_unpaid_with_stock_reserved(): void
    {
        $this->postpayment();

        $order = $this->placeOrder('cod'); // whatever the client sends, the mode decides

        $this->assertSame(PaymentMethod::ManualTransfer, $order->payment_method);
        $this->assertSame(OrderStatus::Pending, $order->order_status); // not sent to the warehouse yet
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        $this->assertNull($order->confirmed_at);

        $reservation = StockReservation::where('order_id', $order->id)->sole();
        $this->assertSame('reserved', $reservation->status);
        $this->assertTrue($reservation->expires_at->gt(now()->addHours(23)), 'stock is held for the post-payment hold (24h default)');
    }

    public function test_instructions_list_city_and_all_city_accounts_only(): void
    {
        $this->postpayment();
        $other = $this->makeCity('Itahari');
        $this->account(['title' => 'Dharan QR', 'type' => 'qr', 'qr_image' => 'payment-qrs/d.png', 'sort_order' => 1], [$this->city->id]);
        $this->account(['title' => 'All-city bank', 'sort_order' => 2]);
        $this->account(['title' => 'Itahari only'], [$other->id]);
        $this->account(['title' => 'Hidden', 'is_active' => false]);
        $this->account(['title' => 'Both cities', 'sort_order' => 3], [$this->city->id, $other->id]);

        $order = $this->placeOrder();
        $instructions = app(PaymentModeService::class)->instructionsFor($order);

        $this->assertSame($order->order_number, $instructions['reference']);
        $this->assertSame(['Dharan QR', 'All-city bank', 'Both cities'], array_column($instructions['accounts'], 'title'));
        $this->assertStringContainsString('payment-qrs/d.png', $instructions['accounts'][0]['qr_image_url']);
        $this->assertStringContainsString($order->order_number, $instructions['note']);
    }

    public function test_api_quote_and_order_expose_mode_and_instructions(): void
    {
        $this->postpayment();
        $this->account();

        $this->postJson('/api/checkout/validate', ['city_id' => $this->city->id, 'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]]])
            ->assertOk()
            ->assertJsonPath('payment_mode', 'postpayment')
            ->assertJsonPath('payment_methods.postpayment', true);

        $order = $this->placeOrder();

        $this->getJson("/api/orders/{$order->order_number}")
            ->assertOk()
            ->assertJsonPath('order.payment_method', 'manual_transfer')
            ->assertJsonPath('order.payment_instructions.reference', $order->order_number)
            ->assertJsonPath('order.payment_instructions.accounts.0.account_number', '0123456789');
    }

    public function test_tracking_page_shows_where_to_pay_until_paid(): void
    {
        $this->postpayment();
        $this->account();
        $order = $this->placeOrder();

        $this->get("/orders/{$order->order_number}/tracking")
            ->assertOk()
            ->assertSee('Complete your payment')
            ->assertSee('0123456789');

        app(PaymentModeService::class)->markManualPaymentReceived($order, 'TXN-1');

        $this->get("/orders/{$order->order_number}/tracking")->assertOk()->assertDontSee('Complete your payment');
    }

    public function test_staff_mark_manual_payment_received(): void
    {
        $this->postpayment();
        $order = $this->placeOrder();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs(User::factory()->create(['role' => UserRole::SuperAdmin]))
            ->test(ListOrders::class)
            ->callTableAction('markManualPayment', $order, ['reference' => 'FPQR-778'])
            ->assertHasNoTableActionErrors();

        $order->refresh();
        $this->assertSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status); // released to the warehouse
        $this->assertNotNull($order->confirmed_at);
        $this->assertSame('confirmed', StockReservation::where('order_id', $order->id)->sole()->status);
        $this->assertSame('FPQR-778', $order->payments()->first()->transaction_id);
        $this->assertNull(app(PaymentModeService::class)->instructionsFor($order));
    }

    public function test_marking_paid_after_the_hold_lapsed_holds_stock_again(): void
    {
        $this->postpayment();
        $order = $this->placeOrder();

        $this->travel(25)->hours();
        app(StockReservationService::class)->releaseExpired();
        $this->assertSame('expired', StockReservation::where('order_id', $order->id)->sole()->status);

        app(PaymentModeService::class)->markManualPaymentReceived($order, 'BANK-1', null);

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertSame(1, StockReservation::where('order_id', $order->id)->where('status', 'confirmed')->count());
    }

    public function test_only_super_admin_manages_payment_mode_and_accounts(): void
    {
        $finance = User::factory()->create(['role' => UserRole::Finance]);
        $this->actingAs($finance)->get('/admin/payment-settings')->assertForbidden();
        $this->actingAs($finance)->get('/admin/payment-accounts')->assertForbidden();

        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $this->actingAs($admin)->get('/admin/payment-settings')->assertOk()->assertSee('Post-payment');
        $this->actingAs($admin)->get('/admin/payment-accounts')->assertOk();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)
            ->test(PaymentSettings::class)
            ->fillForm(['mode' => 'postpayment'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(app(PaymentModeService::class)->isPostpayment());
    }
}
