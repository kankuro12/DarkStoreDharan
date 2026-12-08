<?php

namespace App\Filament\Rider\Pages;

use App\Models\DeliveryAgent;
use App\Models\Order;
use App\Services\Delivery\RiderDeliveryService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class MyDeliveries extends Page
{
    protected string $view = 'filament.rider.pages.my-deliveries';

    protected static ?string $navigationLabel = 'My Deliveries';

    protected static ?string $title = 'My Deliveries';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    public static function canAccess(): bool
    {
        $rider = auth('delivery')->user();

        // Suspended riders keep access only to finish orders already in their hands.
        return (bool) ($rider?->isApproved() || $rider?->hasInFlightDeliveries());
    }

    /**
     * @return Collection<int, Order>
     */
    public function getOrdersProperty(): Collection
    {
        return $this->deliveries()->openOrders($this->rider());
    }

    public function getStatsProperty(): array
    {
        return $this->deliveries()->stats($this->rider());
    }

    public function markPickedUp(int $orderId): void
    {
        $this->step($orderId, 'picked_up');
    }

    public function markOutForDelivery(int $orderId): void
    {
        $this->step($orderId, 'out_for_delivery');
    }

    public function markDelivered(int $orderId): void
    {
        if ($order = $this->step($orderId, 'delivered', notify: false)) {
            Notification::make()->title("Order {$order->order_number} marked delivered.")->success()->send();
        }
    }

    public function markFailed(int $orderId): void
    {
        $this->step($orderId, 'failed');
    }

    private function step(int $orderId, string $step, bool $notify = true): ?Order
    {
        $order = $this->deliveries()->advance($this->rider(), $orderId, $step);

        if (! $order) {
            Notification::make()->title('Order not found in your deliveries, or it has already moved on.')->danger()->send();

            return null;
        }

        if ($notify) {
            Notification::make()->title("Order {$order->order_number}: {$order->delivery_status->label()}")->success()->send();
        }

        return $order;
    }

    private function rider(): DeliveryAgent
    {
        return auth('delivery')->user();
    }

    private function deliveries(): RiderDeliveryService
    {
        return app(RiderDeliveryService::class);
    }
}
