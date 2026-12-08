<?php

namespace App\Http\Controllers\Api\Partner;

use App\Enums\DeliveryStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\VehicleType;
use App\Enums\VerificationStatus;
use App\Filament\Rider\Pages\Auth\RiderRegister;
use App\Http\Controllers\Controller;
use App\Models\DeliveryAgent;
use App\Models\Order;
use App\Services\Delivery\DeliveryOfferService;
use App\Services\Delivery\RiderDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Rider app API: the same offer board and delivery steps as the /rider web panel. */
class RiderController extends Controller
{
    use IssuesAppTokens, SignsUpPartners;

    private const ORDER_RELATIONS = ['items', 'address.deliveryZone', 'city', 'warehouse'];

    public function __construct(
        private readonly DeliveryOfferService $offers,
        private readonly RiderDeliveryService $deliveries,
    ) {}

    public function login(Request $request): JsonResponse
    {
        [$rider, $token] = $this->issueToken($request, DeliveryAgent::class, 'rider');

        return response()->json(['token' => $token, 'rider' => $this->profile($rider)]);
    }

    public function signupOptions(): JsonResponse
    {
        return response()->json(['cities' => $this->activeCities(), 'vehicles' => $this->enumOptions(VehicleType::class)]);
    }

    public function signupCode(Request $request): JsonResponse
    {
        return $this->sendSignupCode($request, DeliveryAgent::class, RiderRegister::OTP_PURPOSE);
    }

    /** Creates a phone-verified draft rider (as the /rider/register page does) and signs them in. */
    public function signup(Request $request): JsonResponse
    {
        $phone = $this->signupPhone($request, DeliveryAgent::class);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'otp_code' => 'required|string|size:6',
            'email' => 'nullable|email|max:255|unique:delivery_agents,email',
            'password' => ['required', 'confirmed', Password::default()],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('status', 'active')],
            'vehicle_type' => ['required', Rule::enum(VehicleType::class)],
            'device_name' => 'nullable|string|max:80',
        ]);
        $this->assertSignupCode($phone, $data['otp_code'], RiderRegister::OTP_PURPOSE);

        $rider = DeliveryAgent::create([
            'name' => $data['name'],
            'phone' => $phone,
            'email' => $data['email'] ?? null,
            'password' => $data['password'],
            'city_id' => $data['city_id'],
            'vehicle_type' => $data['vehicle_type'],
            'status' => 'active',
            'availability' => 'offline',
            'verification_status' => VerificationStatus::Draft,
            'phone_verified_at' => now(),
        ]);

        return response()->json([
            'token' => $rider->createToken($data['device_name'] ?? 'app', ['rider'])->plainTextToken,
            'rider' => $this->profile($rider),
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['rider' => $this->profile($this->rider($request))]);
    }

    public function availability(Request $request): JsonResponse
    {
        $online = $request->validate(['online' => 'required|boolean'])['online'];
        $rider = $this->rider($request);

        if ($online && ! $rider->goOnline()) {
            return $this->refuse(match (true) {
                ! $rider->isApproved() => 'Your account needs to be approved before you can take deliveries.',
                $rider->training_completed_at === null => 'You can go online once DarkStore marks your training complete.',
                default => 'Your account is not active for deliveries. Please contact DarkStore.',
            });
        }

        if (! $online && ! $rider->goOffline()) {
            return $this->refuse('Finish or hand back your current deliveries before going offline.');
        }

        return response()->json(['rider' => $this->profile($rider->fresh())]);
    }

    public function offers(Request $request): JsonResponse
    {
        $rider = $this->rider($request);

        return response()->json([
            'online' => $rider->availability === 'available',
            'open_deliveries' => $rider->openDeliveriesCount(),
            'max_open_deliveries' => DeliveryOfferService::MAX_OPEN_DELIVERIES,
            'offers' => $this->offers->openOffersFor($rider)->map(fn (Order $order) => [
                'id' => $order->id,
                'pay' => $order->currentOfferPay(),
                'distance_km' => DeliveryOfferService::distanceKm($order),
                // Until accepted the rider sees the area only, never the customer's name, phone or street.
                'area' => $order->address?->deliveryZone?->name ?? $order->address?->area,
                'pickup' => $order->warehouse?->name,
                'item_count' => (int) $order->items->sum('quantity'),
                'order_total' => (float) $order->grand_total,
                'collect_cash' => $this->cashToCollect($order),
                'offered_at' => $order->offer_opened_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function accept(Request $request, Order $order): JsonResponse
    {
        if (! $this->offers->accept($order, $this->rider($request)->fresh())) {
            return $this->refuse('Another rider took this order, or you already carry the most deliveries allowed.', 409);
        }

        return response()->json(['success' => true, 'order' => $this->delivery($order->fresh(self::ORDER_RELATIONS))]);
    }

    public function decline(Request $request, Order $order): JsonResponse
    {
        $this->offers->decline($order, $this->rider($request));

        return response()->json(['success' => true]);
    }

    public function deliveries(Request $request): JsonResponse
    {
        $rider = $this->rider($request);

        return response()->json([
            'stats' => $this->deliveries->stats($rider),
            'orders' => $this->deliveries->openOrders($rider)->map(fn (Order $order) => $this->delivery($order))->values(),
        ]);
    }

    public function step(Request $request, int $order, string $step): JsonResponse
    {
        $updated = $this->deliveries->advance($this->rider($request), $order, str_replace('-', '_', $step));

        if (! $updated) {
            return $this->refuse("This order isn't in your deliveries any more, or it has already moved on. Pull down to refresh.", 409);
        }

        return response()->json(['success' => true, 'order' => $this->delivery($updated->fresh(self::ORDER_RELATIONS))]);
    }

    public function history(Request $request): JsonResponse
    {
        $rider = $this->rider($request);
        $delivered = Order::query()
            ->where('delivery_agent_id', $rider->id)
            ->where('delivery_status', DeliveryStatus::Delivered);
        $thisWeek = (clone $delivered)->where('delivered_at', '>=', now()->startOfWeek());

        return response()->json([
            'earned_this_week' => (float) (clone $thisWeek)->sum('rider_pay'),
            'delivered_this_week' => (clone $thisWeek)->count(),
            'orders' => (clone $delivered)->with('address.deliveryZone')->latest('delivered_at')->limit(50)->get()
                ->map(fn (Order $order) => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'area' => $order->address?->deliveryZone?->name ?? $order->address?->area,
                    'rider_pay' => (float) $order->rider_pay,
                    'delivered_at' => $order->delivered_at?->toIso8601String(),
                ])->values(),
        ]);
    }

    private function delivery(Order $order): array
    {
        $address = $order->address;

        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'delivery_status' => $order->delivery_status->value,
            'delivery_status_label' => $order->delivery_status->label(),
            'next_steps' => collect(RiderDeliveryService::STEPS)
                ->filter(fn (array $rule) => in_array($order->delivery_status, $rule['from'], true))
                ->keys()->values(),
            'rider_pay' => $order->rider_pay !== null ? (float) $order->rider_pay : null,
            'order_total' => (float) $order->grand_total,
            'payment_label' => $order->payment_method->label(),
            'collect_cash' => $this->cashToCollect($order),
            'pickup' => $order->warehouse ? ['name' => $order->warehouse->name, 'address' => $order->warehouse->address] : null,
            'customer' => [
                'name' => $address?->full_name,
                'phone' => $address?->phone,
                'address' => $address?->formatted_address,
                'area' => $address?->deliveryZone?->name ?? $address?->area,
                'landmark' => $address?->landmark,
                'map_url' => $address?->map_url,
            ],
            'note' => $order->notes ?: $address?->delivery_notes,
            'items' => $order->items->map(fn ($item) => ['name' => $item->product_name, 'quantity' => (int) $item->quantity])->values(),
        ];
    }

    private function cashToCollect(Order $order): float
    {
        return $order->payment_method === PaymentMethod::Cod && $order->payment_status !== PaymentStatus::Paid
            ? (float) $order->grand_total
            : 0.0;
    }

    private function profile(DeliveryAgent $rider): array
    {
        $rider->loadMissing('city');

        return [
            'id' => $rider->id,
            'name' => $rider->name,
            'phone' => $rider->phone,
            'email' => $rider->email,
            'city' => $rider->city?->name,
            'verification_status' => $rider->verification_status?->value,
            'verification_label' => $rider->verification_status?->label(),
            'approved' => $rider->isApproved(),
            'training_completed' => $rider->training_completed_at !== null,
            'rejection_reason' => $rider->rejection_reason,
            'online' => $rider->availability === 'available',
            'has_in_flight_deliveries' => $rider->hasInFlightDeliveries(),
        ];
    }

    private function rider(Request $request): DeliveryAgent
    {
        return $request->user();
    }
}
