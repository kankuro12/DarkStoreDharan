<?php

namespace App\Services\Checkout;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\CartValidationException;
use App\Jobs\SendOrderTrackingSms;
use App\Models\Address;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Services\Cart\CartService;
use App\Services\Fulfillment\WarehouseSelector;
use App\Services\Inventory\StockReservationService;
use App\Services\Payment\PaymentMethodService;
use App\Services\Payment\PaymentModeService;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckoutService
{
    public function __construct(
        protected WarehouseSelector $warehouseSelector,
        protected PricingService $pricingService,
        protected PaymentMethodService $paymentMethodService,
        protected StockReservationService $stockReservationService,
        protected CartService $cartService
    ) {}

    /**
     * Complete order placement with atomic locking, verification, and snapshots (§16, §18, §20, §38.2).
     *
     * @param array{
     *     city_id: int,
     *     address_id?: int,
     *     address?: array,
     *     items: array<array{variant_id: int, quantity: int}>,
     *     payment_method: string,
     *     coupon_code?: string,
     *     notes?: string
     * } $data
     *
     * @throws CartValidationException
     */
    public function placeOrder(array $data, ?Customer $customer = null): Order
    {
        $cityId = (int) $data['city_id'];
        $items = $data['items'] ?? [];
        $paymentMethod = PaymentMethod::tryFrom($data['payment_method']) ?? PaymentMethod::Cod;

        // The system-wide payment mode is authoritative: post-payment orders are always paid
        // afterwards by QR / bank transfer, and that option does not exist in prepayment mode.
        if (app(PaymentModeService::class)->isPostpayment()) {
            $paymentMethod = PaymentMethod::ManualTransfer;
        } elseif ($paymentMethod === PaymentMethod::ManualTransfer) {
            throw new CartValidationException('Paying after ordering is not available right now. Please choose another payment method.');
        }
        $couponCode = $data['coupon_code'] ?? null;
        $notes = $data['notes'] ?? null;

        if (empty($items)) {
            throw new CartValidationException('Cannot place an order with an empty cart.');
        }

        $city = City::findOrFail($cityId);

        // 1. Resolve or create delivery address
        $address = null;
        if (! empty($data['address_id'])) {
            // Saved addresses belong to a customer; never let one order use someone else's.
            $address = $customer
                ? Address::where('customer_id', $customer->id)->find($data['address_id'])
                : null;

            if (! $address) {
                throw new CartValidationException('The selected delivery address is not available.');
            }
        } elseif (! empty($data['address'])) {
            $addrData = $data['address'];
            $area = DeliveryZone::resolveAddressArea($cityId, $addrData['delivery_zone_id'] ?? null);
            $address = Address::create([
                'customer_id' => $customer?->id,
                'city_id' => $cityId,
                'delivery_zone_id' => $area['delivery_zone_id'],
                'full_name' => $addrData['full_name'],
                'phone' => $addrData['phone'],
                'area' => $area['area'],
                'street' => $addrData['street'],
                'landmark' => $addrData['landmark'] ?? null,
                'latitude' => isset($addrData['latitude']) ? (string) $addrData['latitude'] : null,
                'longitude' => isset($addrData['longitude']) ? (string) $addrData['longitude'] : null,
                'delivery_notes' => $addrData['delivery_notes'] ?? null,
            ]);
        }

        // 2. Select warehouse capable of 100% fulfillment (§15)
        $warehouse = $this->warehouseSelector->selectWarehouseForOrder($cityId, $items);

        // 3. Authoritative server-side pricing recalculation (§38.2)
        $zoneId = $address?->delivery_zone_id;
        $pricing = $this->pricingService->calculate($cityId, $items, $couponCode, $zoneId, $warehouse->id);

        // 4. Verify payment method eligibility (§10, §11, §38.4)
        $methodRules = $this->paymentMethodService->resolveAvailableMethods(
            $cityId,
            $pricing['grand_total'],
            $items,
            $customer,
            $address
        );

        if ($paymentMethod === PaymentMethod::Cod && ! $methodRules['cod']) {
            $reason = implode(' ', $methodRules['cod_disabled_reasons']);
            throw new CartValidationException("Cash on Delivery is unavailable for this order: {$reason}");
        }

        // 5. Atomic Reservation and Order Creation (§21)
        $order = DB::transaction(function () use (
            $customer,
            $city,
            $warehouse,
            $address,
            $pricing,
            $paymentMethod,
            $notes
        ) {
            // Reserve inventory with row locks
            $reservations = $this->stockReservationService->reserve(
                $warehouse->id,
                $pricing['items'],
                null,
                session()->getId(),
                // 25 min to finish an online payment; a post-payment order keeps its stock held while staff verify the transfer
                $paymentMethod === PaymentMethod::ManualTransfer ? app(PaymentModeService::class)->holdHours() * 60 : 25
            );

            $orderNumber = 'ORD-'.date('ymd').'-'.strtoupper(Str::random(5));

            $isCod = $paymentMethod === PaymentMethod::Cod;
            $isManual = $paymentMethod === PaymentMethod::ManualTransfer;
            // COD orders go straight to the warehouse. Post-payment orders wait (Pending, unpaid, stock held)
            // until staff verify the transfer and mark them paid.
            $settledLater = $isCod;

            $order = Order::create([
                'order_number' => $orderNumber,
                'customer_id' => $customer?->id,
                'city_id' => $city->id,
                'warehouse_id' => $warehouse->id,
                'address_id' => $address?->id,
                'subtotal' => $pricing['subtotal'],
                'discount' => $pricing['discount'],
                'delivery_fee' => $pricing['delivery_fee'],
                'delivery_charge_mode' => $pricing['delivery_charge_mode'],
                'delivery_weight_kg' => $pricing['cart_weight_kg'],
                'tax' => $pricing['tax'],
                'grand_total' => $pricing['grand_total'],
                'payment_method' => $paymentMethod,
                'order_status' => $settledLater ? OrderStatus::Confirmed : OrderStatus::Pending,
                'payment_status' => ($settledLater || $isManual) ? PaymentStatus::Unpaid : PaymentStatus::Pending,
                'delivery_status' => DeliveryStatus::Pending,
                'placed_at' => now(),
                'confirmed_at' => $settledLater ? now() : null,
                'notes' => $notes,
            ]);

            // Link reservations to order
            foreach ($reservations as $reservation) {
                $reservation->update(['order_id' => $order->id]);
            }

            // Create immutable OrderItem snapshots (§16, §38.2), incl. the vendor's agreed supply price for settlement
            $variants = ProductVariant::with('product:id,vendor_id')
                ->whereIn('id', array_column($pricing['items'], 'variant_id'))
                ->get()
                ->keyBy('id');

            foreach ($pricing['items'] as $calcItem) {
                $variant = $variants->get($calcItem['variant_id']);

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $calcItem['product_id'],
                    'variant_id' => $calcItem['variant_id'],
                    'vendor_id' => $variant?->product?->vendor_id,
                    'unit_supply_price' => $variant?->product?->vendor_id ? $variant->supply_price : null,
                    'product_name' => $calcItem['product_name'],
                    'sku' => $calcItem['sku'],
                    'quantity' => $calcItem['quantity'],
                    'unit_price' => $calcItem['unit_price'],
                    'discount' => 0.00,
                    'tax' => 0.00,
                    'total' => $calcItem['total'],
                ]);
            }

            // If COD, confirm stock immediately (§20)
            if ($settledLater) {
                $this->stockReservationService->confirm($order);
            }

            // Record initial lifecycle status log (customer-driven; no staff user row)
            $order->statusLogs()->create([
                'user_id' => null,
                'status_type' => 'order',
                'from_status' => null,
                'to_status' => $order->order_status->value,
                'reason' => match (true) {
                    $isCod => 'Order placed and confirmed with Cash on Delivery',
                    $isManual => 'Order placed and held; waiting for the customer\'s QR / bank transfer to be verified',
                    default => 'Order placed, awaiting digital payment confirmation',
                },
            ]);

            // Record Coupon Usage
            if ($pricing['coupon']) {
                $pricing['coupon']->increment('used_count');
            }

            // Clear session cart
            $this->cartService->clear();

            // Append-only audit record (§31.7)
            AuditLog::record(
                'order_placed',
                $order,
                null,
                [
                    'order_number' => $order->order_number,
                    'grand_total' => $order->grand_total,
                    'warehouse' => $warehouse->name,
                    'city' => $city->name,
                ],
                'New order placed by customer',
                null
            );

            return $order;
        });

        // Send the live order-tracking link by SMS once the order is durably committed.
        SendOrderTrackingSms::dispatch($order->id);

        return $order;
    }

    /**
     * Confirm prepaid payment via server-to-server gateway callback (§18, §38.2).
     */
    public function confirmPrepaidOrder(Order $order, string $transactionId, array $gatewayPayload = []): void
    {
        DB::transaction(function () use ($order, $transactionId, $gatewayPayload) {
            $order->payment_status = PaymentStatus::Paid;
            $order->order_status = OrderStatus::Confirmed;
            $order->confirmed_at = now();
            $order->save();

            // Create Payment record
            $order->payments()->create([
                'transaction_id' => $transactionId,
                'gateway' => $order->payment_method->value,
                'amount' => $order->grand_total,
                'status' => 'paid',
                'raw_response' => $gatewayPayload,
            ]);

            // Convert temporary stock reservation to permanent deduction
            $this->stockReservationService->confirm($order);

            // Log status transition
            $order->statusLogs()->create([
                'status_type' => 'payment',
                'from_status' => PaymentStatus::Pending->value,
                'to_status' => PaymentStatus::Paid->value,
                'reason' => 'Online payment verified with gateway. Transaction ID: '.$transactionId,
            ]);

            $order->statusLogs()->create([
                'status_type' => 'order',
                'from_status' => OrderStatus::Pending->value,
                'to_status' => OrderStatus::Confirmed->value,
                'reason' => 'Order auto-confirmed upon successful payment verification',
            ]);
        });
    }
}
