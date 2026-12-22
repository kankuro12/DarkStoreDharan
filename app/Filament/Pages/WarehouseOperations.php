<?php

namespace App\Filament\Pages;

use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\DeliveryAgent;
use App\Models\Order;
use App\Models\Warehouse;
use App\Services\Delivery\DeliveryOfferService;
use App\Support\CityScope;
use App\Support\WarehouseScope;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class WarehouseOperations extends Page
{
    protected string $view = 'filament.pages.warehouse-operations';

    protected static ?string $navigationLabel = 'Warehouse Floor Operations';

    protected static ?string $title = 'Warehouse Floor Operations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    public ?int $selectedWarehouseId = null;

    public string $scannedSku = '';

    public ?string $scanResult = null;

    /** Staff's manual rider choice per order id, used when an offer goes unclaimed. */
    public array $manualRider = [];

    public function mount(): void
    {
        // Warehouse managers are pinned to their store and never get the switcher.
        if (WarehouseScope::managedWarehouseId()) {
            $this->selectedWarehouseId = WarehouseScope::managedWarehouseId();

            return;
        }

        $user = auth()->user();
        if ($user && $user->warehouse_id && WarehouseScope::canAccessWarehouse($user->warehouse_id)) {
            $this->selectedWarehouseId = $user->warehouse_id;
        } else {
            $this->selectedWarehouseId = $this->warehouses->first()?->id;
        }
    }

    public function lockedWarehouseName(): ?string
    {
        return WarehouseScope::managedOnly() ? WarehouseScope::managedWarehouseName() : null;
    }

    /**
     * Floor actions may only ever touch the manager's own warehouse (or a warehouse
     * inside the staff member's city) — stops forged Livewire calls reaching through.
     */
    private function scopedWarehouseId(): ?int
    {
        if (WarehouseScope::managedWarehouseId()) {
            return WarehouseScope::managedWarehouseId();
        }

        if ($this->selectedWarehouseId && WarehouseScope::canAccessWarehouse($this->selectedWarehouseId)) {
            return $this->selectedWarehouseId;
        }

        return $this->warehouses->first()?->id;
    }

    private function findScopedOrder(int $orderId): Order
    {
        $order = Order::findOrFail($orderId);
        abort_unless(
            WarehouseScope::canAccessWarehouse($order->warehouse_id) && CityScope::canAccessCity($order->city_id),
            403
        );

        return $order;
    }

    public function getWarehousesProperty()
    {
        return Warehouse::active()
            ->when(
                CityScope::managedCityId(),
                fn ($query, int $cityId) => $query->whereHas('cities', fn ($cities) => $cities->whereKey($cityId))
            )
            ->get();
    }

    public function getOrdersProperty(): array
    {
        if (! $this->scopedWarehouseId()) {
            return [
                'new' => collect(),
                'picking' => collect(),
                'packing' => collect(),
                'ready' => collect(),
                'dispatched' => collect(),
            ];
        }

        $baseQuery = Order::with(['items', 'address', 'deliveryAgent'])
            ->where('warehouse_id', $this->scopedWarehouseId())
            ->latest('placed_at');

        return [
            'new' => (clone $baseQuery)->where('order_status', OrderStatus::Confirmed)->get(),
            'picking' => (clone $baseQuery)->where('order_status', OrderStatus::Processing)->get(),
            'packing' => (clone $baseQuery)->where('order_status', OrderStatus::Packed)->get(),
            'ready' => (clone $baseQuery)->where('order_status', OrderStatus::ReadyForDispatch)->get(),
            'dispatched' => (clone $baseQuery)->where('order_status', OrderStatus::Dispatched)->get(),
        ];
    }

    public function getAvailableRidersProperty()
    {
        if (! $this->scopedWarehouseId()) {
            return collect();
        }

        $warehouse = Warehouse::find($this->scopedWarehouseId());
        $cityId = $warehouse?->cities()->first()?->id;

        return DeliveryAgent::eligibleForDispatch()
            ->where('city_id', $cityId)
            ->get();
    }

    public function startPicking(int $orderId): void
    {
        $order = $this->findScopedOrder($orderId);
        $order->transitionOrderStatus(OrderStatus::Processing, 'Picker started item collection', auth()->id());

        AuditLog::record('warehouse_picking_started', $order, null, ['status' => 'processing'], 'Picker began picking order items');

        Notification::make()
            ->title("Order #{$order->order_number} moved to PICKING")
            ->success()
            ->send();
    }

    public function finishPacking(int $orderId): void
    {
        $order = $this->findScopedOrder($orderId);
        $order->transitionOrderStatus(OrderStatus::Packed, 'Items picked and verified. Bag sealed.', auth()->id());

        AuditLog::record('warehouse_packing_finished', $order, null, ['status' => 'packed'], 'Items packed into bag');

        Notification::make()
            ->title("Order #{$order->order_number} moved to PACKED")
            ->success()
            ->send();
    }

    public function markReady(int $orderId): void
    {
        $order = $this->findScopedOrder($orderId);
        $order->transitionOrderStatus(OrderStatus::ReadyForDispatch, 'Order staged at dispatch bay', auth()->id());

        AuditLog::record('warehouse_order_ready', $order, null, ['status' => 'ready_for_dispatch'], 'Order waiting for rider pickup');

        Notification::make()
            ->title("Order #{$order->order_number} is READY FOR DISPATCH")
            ->info()
            ->send();
    }

    public function dispatchOrder(int $orderId, ?int $riderId = null): void
    {
        $order = $this->findScopedOrder($orderId);

        $riderId ??= $this->manualRider[$orderId] ?? null;
        $offers = app(DeliveryOfferService::class);

        if ($riderId && (int) $order->delivery_agent_id !== (int) $riderId) {
            $rider = DeliveryAgent::eligibleForDispatch()->where('city_id', $order->city_id)->find($riderId);
            abort_unless($rider, 422, 'That rider cannot take orders in this city.');

            // The board can be stale: never replace a rider who accepted since staff made their pick.
            if ($order->delivery_agent_id || ! $offers->assignManually($order, $rider, auth()->id())) {
                unset($this->manualRider[$orderId]);
                Notification::make()
                    ->title('A rider already accepted this order')
                    ->body('Rider: '.($order->fresh()->deliveryAgent?->name ?? 'unknown').'. Dispatch again to hand it to them.')
                    ->warning()
                    ->send();

                return;
            }
        } elseif (! $order->delivery_agent_id) {
            // Nobody accepted the offer: fall back to the first eligible rider in the city.
            $rider = DeliveryAgent::eligibleForDispatch()->where('city_id', $order->city_id)->first();
            if ($rider) {
                $offers->assignManually($order, $rider, auth()->id());
            }
        }

        $order->transitionOrderStatus(OrderStatus::Dispatched, 'Handed over to rider for fast delivery', auth()->id());

        AuditLog::record('warehouse_order_dispatched', $order, null, ['status' => 'dispatched'], 'Handed over to rider');

        Notification::make()
            ->title("Order #{$order->order_number} DISPATCHED!")
            ->success()
            ->send();
    }

    public function scanBarcode(): void
    {
        $sku = strtoupper(trim($this->scannedSku));
        if (empty($sku)) {
            return;
        }

        $orders = $this->orders['picking']->merge($this->orders['new']);
        $matched = false;

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if (strtoupper($item->sku) === $sku) {
                    $this->scanResult = "MATCH! Found SKU [{$sku}] in Order #{$order->order_number} ({$item->product_name} x {$item->quantity})";
                    $matched = true;
                    break 2;
                }
            }
        }

        if (! $matched) {
            $this->scanResult = "NO MATCH: SKU [{$sku}] not needed in currently pending orders.";
        }

        $this->scannedSku = '';
    }
}
