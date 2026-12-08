<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\DeliveryAgent;
use App\Models\Order;
use Illuminate\Support\Collection;

/**
 * A rider's own deliveries: shared by the rider web panel (My Deliveries) and the rider app API,
 * so both enforce the same ownership and step order.
 */
class RiderDeliveryService
{
    /** Which delivery statuses each rider step may start from. */
    public const STEPS = [
        'picked_up' => ['from' => [DeliveryStatus::Pending, DeliveryStatus::Assigned], 'to' => DeliveryStatus::PickedUp, 'reason' => 'Rider picked up the bag from the dark store'],
        'out_for_delivery' => ['from' => [DeliveryStatus::PickedUp, DeliveryStatus::Failed], 'to' => DeliveryStatus::OutForDelivery, 'reason' => 'Rider is on the way to the customer'],
        'delivered' => ['from' => [DeliveryStatus::OutForDelivery], 'to' => DeliveryStatus::Delivered, 'reason' => 'Delivered to customer by rider'],
        'failed' => ['from' => [DeliveryStatus::OutForDelivery], 'to' => DeliveryStatus::Failed, 'reason' => 'Delivery attempt failed'],
    ];

    /** @return Collection<int, Order> */
    public function openOrders(DeliveryAgent $rider): Collection
    {
        return Order::query()
            ->with(['items', 'address.deliveryZone', 'city', 'warehouse'])
            ->where('delivery_agent_id', $rider->id)
            ->whereNotIn('delivery_status', [DeliveryStatus::Delivered, DeliveryStatus::Returned])
            ->when(! $rider->isApproved(), fn ($query) => $query->whereIn('delivery_status', DeliveryAgent::IN_FLIGHT_STATUSES))
            ->where('order_status', '!=', OrderStatus::Cancelled->value)
            ->orderByDesc('dispatched_at')
            ->get();
    }

    /** @return array{earnedToday: float, open: int, deliveredToday: int, cashToCollect: float} */
    public function stats(DeliveryAgent $rider): array
    {
        $delivered = Order::query()
            ->where('delivery_agent_id', $rider->id)
            ->where('delivery_status', DeliveryStatus::Delivered)
            ->whereDate('delivered_at', today());

        $cashToCollect = Order::query()
            ->where('delivery_agent_id', $rider->id)
            ->where('payment_method', PaymentMethod::Cod)
            ->where('payment_status', '!=', PaymentStatus::Paid)
            ->where('delivery_status', '!=', DeliveryStatus::Delivered)
            ->where('order_status', '!=', OrderStatus::Cancelled->value)
            ->sum('grand_total');

        return [
            'earnedToday' => (float) (clone $delivered)->sum('rider_pay'),
            'open' => $this->openOrders($rider)->count(),
            'deliveredToday' => (clone $delivered)->count(),
            'cashToCollect' => (float) $cashToCollect,
        ];
    }

    /** Riders can only act on orders assigned to themselves; suspended riders only on bags in hand. */
    public function findOwnOrder(DeliveryAgent $rider, int $orderId): ?Order
    {
        return Order::query()
            ->whereKey($orderId)
            ->where('delivery_agent_id', $rider->id)
            ->when(! $rider->isApproved(), fn ($query) => $query->whereIn('delivery_status', DeliveryAgent::IN_FLIGHT_STATUSES))
            ->first();
    }

    /**
     * Move one of the rider's orders a step along. Returns the updated order, or null when the order
     * isn't theirs or the step doesn't follow from where the order is now.
     */
    public function advance(DeliveryAgent $rider, int $orderId, string $step): ?Order
    {
        $rule = self::STEPS[$step] ?? null;
        $order = $this->findOwnOrder($rider, $orderId);

        if (! $rule || ! $order || ! in_array($order->delivery_status, $rule['from'], true)
            || $order->order_status === OrderStatus::Cancelled) {
            return null;
        }

        $from = $order->delivery_status;
        $order->delivery_status = $rule['to'];
        $order->save();

        $order->statusLogs()->create([
            'user_id' => null,
            'status_type' => 'delivery',
            'from_status' => $from?->value,
            'to_status' => $rule['to']->value,
            'reason' => $rule['reason'],
        ]);

        if ($rule['to'] === DeliveryStatus::Delivered) {
            $order->transitionOrderStatus(OrderStatus::Delivered, $rule['reason']);
        }

        return $order;
    }
}
