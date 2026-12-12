<?php

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\OutOfStockException;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\Setting;
use App\Models\StockReservation;
use App\Services\Inventory\StockReservationService;
use Illuminate\Support\Facades\DB;

/**
 * System-wide payment mode, chosen by a super admin (Admin › Payment Settings):
 *  - prepayment:  the current checkout: COD or another payment channel settles the order as placed.
 *  - postpayment: the order is placed first; the customer then pays manually into one of the
 *                 city's QR codes / bank accounts, quoting the order number in the remarks,
 *                 and staff mark the order paid. Until then the order waits as Pending with its
 *                 stock held, and only goes to the warehouse once it is marked paid.
 */
class PaymentModeService
{
    public const PREPAYMENT = 'prepayment';

    public const POSTPAYMENT = 'postpayment';

    public const SETTING = 'payment_mode';

    /** How long an unpaid post-payment order keeps its stock held, in hours. */
    public const HOLD_SETTING = 'payment_hold_hours';

    public const DEFAULT_HOLD_HOURS = 24;

    public function __construct(private StockReservationService $reservations) {}

    public function mode(): string
    {
        return Setting::get(self::SETTING) === self::POSTPAYMENT ? self::POSTPAYMENT : self::PREPAYMENT;
    }

    public function isPostpayment(): bool
    {
        return $this->mode() === self::POSTPAYMENT;
    }

    public function holdHours(): int
    {
        $hours = (int) Setting::get(self::HOLD_SETTING, self::DEFAULT_HOLD_HOURS);

        return $hours > 0 ? $hours : self::DEFAULT_HOLD_HOURS;
    }

    /**
     * Staff confirm a manual (QR / bank) payment arrived for a post-payment order.
     * A held (Pending) order is then confirmed and its stock deducted, which releases it to the warehouse.
     *
     * @throws OutOfStockException when the hold lapsed and the stock has since sold out
     */
    public function markManualPaymentReceived(Order $order, string $reference, ?int $userId = null): void
    {
        DB::transaction(function () use ($order, $reference, $userId) {
            $from = $order->payment_status;
            $wasHeld = $order->order_status === OrderStatus::Pending;

            if ($wasHeld) {
                // The stock hold may have lapsed while waiting for the transfer: hold it again first.
                $stillHeld = StockReservation::where('order_id', $order->id)->where('status', 'reserved')->exists();
                if (! $stillHeld) {
                    $this->reservations->reserve(
                        $order->warehouse_id,
                        $order->items->map(fn ($item) => ['variant_id' => $item->variant_id, 'quantity' => $item->quantity])->all(),
                        $order->id,
                        null,
                        5,
                    );
                }
                $this->reservations->confirm($order);
            }

            $order->payments()->create([
                'transaction_id' => $reference,
                'gateway' => PaymentMethod::ManualTransfer->value,
                'amount' => $order->grand_total,
                'status' => 'paid',
                'raw_response' => ['verified_by' => $userId],
            ]);

            $order->update(array_filter([
                'payment_status' => PaymentStatus::Paid,
                'order_status' => $wasHeld ? OrderStatus::Confirmed : null,
                'confirmed_at' => $wasHeld ? now() : null,
            ]));

            $order->statusLogs()->create([
                'user_id' => $userId,
                'status_type' => 'payment',
                'from_status' => $from->value,
                'to_status' => PaymentStatus::Paid->value,
                'reason' => 'Manual QR / bank payment verified. Reference: '.$reference,
            ]);

            if ($wasHeld) {
                $order->statusLogs()->create([
                    'user_id' => $userId,
                    'status_type' => 'order',
                    'from_status' => OrderStatus::Pending->value,
                    'to_status' => OrderStatus::Confirmed->value,
                    'reason' => 'Payment verified; order released to the warehouse',
                ]);
            }

            AuditLog::record('manual_payment_verified', $order, ['payment_status' => $from->value], ['payment_status' => PaymentStatus::Paid->value, 'reference' => $reference], null, $userId);
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function accountsForCity(int $cityId): array
    {
        return PaymentAccount::forCity($cityId)->get()->map->toInstruction()->values()->all();
    }

    /**
     * What a customer needs to pay a post-payment order, or null when nothing is owed manually.
     *
     * @return array{reference: string, amount: float, note: string, accounts: array}|null
     */
    public function instructionsFor(Order $order): ?array
    {
        if ($order->payment_method !== PaymentMethod::ManualTransfer
            || $order->order_status === OrderStatus::Cancelled
            || ! in_array($order->payment_status, [PaymentStatus::Unpaid, PaymentStatus::Pending], true)) {
            return null;
        }

        return [
            'reference' => $order->order_number,
            'amount' => (float) $order->grand_total,
            'note' => 'Pay Rs '.number_format((float) $order->grand_total, 2)." and write your order number {$order->order_number} in the payment remarks. We start preparing your order once the payment is verified.",
            'accounts' => $this->accountsForCity($order->city_id),
        ];
    }
}
