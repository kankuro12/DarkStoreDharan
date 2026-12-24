<?php

namespace App\Http\Controllers\Api\Partner;

use App\Enums\BusinessType;
use App\Enums\VerificationStatus;
use App\Filament\Vendor\Pages\Auth\VendorRegister;
use App\Filament\Vendor\Resources\VendorProducts\VendorProductResource;
use App\Filament\Vendor\Widgets\VendorStockOverview;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Vendor;
use App\Services\Vendor\VendorSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Vendor (supplier) app API, mirroring the /vendor web panel: vendors submit products with their
 * supply price, DarkStore staff set selling prices and approve. Never exposes order or customer data.
 */
class VendorController extends Controller
{
    use IssuesAppTokens, SignsUpPartners;

    public function login(Request $request): JsonResponse
    {
        [$vendor, $token] = $this->issueToken($request, Vendor::class, 'vendor');

        return response()->json(['token' => $token, 'vendor' => $this->profile($vendor)]);
    }

    public function signupOptions(): JsonResponse
    {
        return response()->json(['cities' => $this->activeCities(), 'business_types' => $this->enumOptions(BusinessType::class)]);
    }

    public function signupCode(Request $request): JsonResponse
    {
        return $this->sendSignupCode($request, Vendor::class, VendorRegister::OTP_PURPOSE);
    }

    /** Creates a phone-verified draft supplier (as the /vendor/register page does) and signs them in. */
    public function signup(Request $request): JsonResponse
    {
        $phone = $this->signupPhone($request, Vendor::class);
        $data = $request->validate([
            'legal_name' => 'required|string|max:200',
            'business_type' => ['required', Rule::enum(BusinessType::class)],
            'pan_number' => ['required', 'regex:/^\d{9}$/', 'unique:vendors,pan_number'],
            'otp_code' => 'required|string|size:6',
            'email' => 'required|email|max:255|unique:vendors,email',
            'password' => ['required', 'confirmed', Password::default()],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('status', 'active')],
            'device_name' => 'nullable|string|max:80',
        ], ['pan_number.regex' => 'PAN must be exactly 9 digits.']);
        $this->assertSignupCode($phone, $data['otp_code'], VendorRegister::OTP_PURPOSE);

        $vendor = Vendor::create([
            'legal_name' => $data['legal_name'],
            'business_type' => $data['business_type'],
            'pan_number' => $data['pan_number'],
            'phone' => $phone,
            'email' => $data['email'],
            'password' => $data['password'],
            'city_id' => $data['city_id'],
            'status' => 'active',
            'verification_status' => VerificationStatus::Draft,
            'phone_verified_at' => now(),
        ]);

        return response()->json([
            'token' => $vendor->createToken($data['device_name'] ?? 'app', ['vendor'])->plainTextToken,
            'vendor' => $this->profile($vendor),
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['vendor' => $this->profile($this->vendor($request))]);
    }

    public function dashboard(Request $request, VendorSettlementService $settlement): JsonResponse
    {
        $vendor = $this->vendor($request);
        $stock = $this->stock($vendor);
        $month = $settlement->statement($vendor, now()->startOfMonth(), now());

        return response()->json([
            'products' => Product::where('vendor_id', $vendor->id)
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'low_stock_threshold' => VendorStockOverview::LOW_STOCK,
            'low_stock' => collect($stock)->where('low', true)->count(),
            'month' => ['payable' => $month['payable'], 'paid' => $month['paid'], 'balance' => $month['balance']],
            'stock' => $stock,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        return response()->json([
            'products' => Product::where('vendor_id', $this->vendor($request)->id)
                ->with('category:id,name')
                ->withCount('variants')
                ->latest()
                ->get()
                ->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'category' => $product->category?->name,
                    'packs' => $product->variants_count,
                    'status' => $product->status,
                    'status_label' => self::statusLabel($product->status),
                    'editable' => in_array($product->status, VendorProductResource::EDITABLE_STATUSES, true),
                    'updated_at' => $product->updated_at?->toIso8601String(),
                ]),
        ]);
    }

    public function product(Request $request, int $product): JsonResponse
    {
        return response()->json(['product' => $this->productDetail($this->ownProduct($request, $product))]);
    }

    public function options(): JsonResponse
    {
        $brandsEnabled = (bool) config('catalog.brands_enabled');

        return response()->json([
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'parent_id']),
            'brands_enabled' => $brandsEnabled,
            'brands' => $brandsEnabled ? Brand::query()->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $vendor = $this->vendor($request);
        $data = $this->validateProduct($request);
        $fields = config('catalog.brands_enabled')
            ? ['name', 'category_id', 'brand_id', 'description']
            : ['name', 'category_id', 'description'];

        $product = DB::transaction(function () use ($vendor, $data, $fields) {
            $slug = Str::slug($data['name']);
            $product = Product::create([
                ...collect($data)->only($fields)->all(),
                'vendor_id' => $vendor->id,
                'status' => 'pending_review',
                'slug' => Product::where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(5)) : $slug,
            ]);

            foreach ($data['variants'] as $variant) {
                // Selling price is set by DarkStore staff; start the base price at cost until they do.
                $product->variants()->create([...$this->variantFields($variant), 'price' => $variant['supply_price'], 'status' => 'active']);
            }

            return $product;
        });

        return response()->json(['success' => true, 'product' => $this->productDetail($product)], 201);
    }

    public function update(Request $request, int $product): JsonResponse
    {
        $product = $this->ownProduct($request, $product);

        if (! in_array($product->status, VendorProductResource::EDITABLE_STATUSES, true)) {
            return $this->refuse('Live or paused products can only be changed by DarkStore staff. Contact us to update this one.', 403);
        }

        $data = $this->validateProduct($request, $product);
        $fields = config('catalog.brands_enabled')
            ? ['name', 'category_id', 'brand_id', 'description']
            : ['name', 'category_id', 'description'];

        DB::transaction(function () use ($product, $data, $fields) {
            // Any vendor edit goes back to staff review; status/vendor/slug are never vendor-controlled.
            $product->update([...collect($data)->only($fields)->all(), 'status' => 'pending_review']);

            $keep = [];
            foreach ($data['variants'] as $variant) {
                $existing = isset($variant['id']) ? $product->variants()->whereKey($variant['id'])->first() : null;

                if ($existing) {
                    $existing->update($this->variantFields($variant));
                    $keep[] = $existing->id;
                } else {
                    $keep[] = $product->variants()->create([...$this->variantFields($variant), 'price' => $variant['supply_price'], 'status' => 'active'])->id;
                }
            }

            $product->variants()->whereNotIn('id', $keep)->delete();
        });

        return response()->json(['success' => true, 'product' => $this->productDetail($product->fresh())]);
    }

    public function sales(Request $request, VendorSettlementService $settlement): JsonResponse
    {
        $data = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ]);

        $from = Carbon::parse($data['from'] ?? now()->startOfMonth());
        $to = Carbon::parse($data['to'] ?? now());

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            ...$settlement->statement($this->vendor($request), $from, $to),
        ]);
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $ownVariantIds = $product?->variants()->pluck('id')->all() ?? [];

        $rules = [
            'name' => 'required|string|max:200',
            'category_id' => 'required|integer|exists:categories,id',
            'description' => 'nullable|string|max:5000',
            'variants' => 'required|array|min:1|max:20',
            'variants.*.id' => ['nullable', 'integer', Rule::in($ownVariantIds)],
            'variants.*.name' => 'required|string|max:60',
            'variants.*.sku' => 'required|string|max:60|distinct',
            'variants.*.barcode' => 'nullable|string|max:60',
            'variants.*.weight_kg' => 'nullable|numeric|min:0',
            'variants.*.supply_price' => 'required|numeric|min:1',
        ];

        if (config('catalog.brands_enabled')) {
            $rules['brand_id'] = 'nullable|integer|exists:brands,id';
        }

        $data = $request->validate($rules, [
            'variants.*.sku.distinct' => 'Each pack needs its own SKU.',
            'variants.*.supply_price.required' => 'Enter your price to DarkStore for every pack.',
        ]);

        // SKUs are unique across the whole catalog, ignoring this product's own packs being edited.
        foreach ($data['variants'] as $i => $variant) {
            $taken = ProductVariant::where('sku', $variant['sku'])
                ->when($variant['id'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages(["variants.$i.sku" => "SKU {$variant['sku']} is already used by another product."]);
            }
        }

        return $data;
    }

    private function variantFields(array $variant): array
    {
        return collect($variant)->only(['name', 'sku', 'barcode', 'weight_kg', 'supply_price'])->all();
    }

    private function ownProduct(Request $request, int $id): Product
    {
        return Product::where('vendor_id', $this->vendor($request)->id)->findOrFail($id);
    }

    private function productDetail(Product $product): array
    {
        $brandsEnabled = (bool) config('catalog.brands_enabled');
        $product->load($brandsEnabled ? ['category:id,name', 'brand:id,name', 'variants'] : ['category:id,name', 'variants']);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'category_id' => $product->category_id,
            'category' => $product->category?->name,
            'brand_id' => $brandsEnabled ? $product->brand_id : null,
            'brand' => $brandsEnabled ? $product->brand?->name : null,
            'description' => $product->description,
            'status' => $product->status,
            'status_label' => self::statusLabel($product->status),
            'editable' => in_array($product->status, VendorProductResource::EDITABLE_STATUSES, true),
            'variants' => $product->variants->map(fn (ProductVariant $variant) => [
                'id' => $variant->id,
                'name' => $variant->name,
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                'weight_kg' => $variant->weight_kg !== null ? (float) $variant->weight_kg : null,
                'supply_price' => (float) $variant->getAttribute('supply_price'),
            ])->values(),
        ];
    }

    /** The vendor's own packs and how much DarkStore holds across all dark stores (no store names). */
    private function stock(Vendor $vendor): array
    {
        return ProductVariant::query()
            ->whereHas('product', fn ($query) => $query->where('vendor_id', $vendor->id))
            ->with('product:id,name,status')
            ->withSum('inventories as on_hand', 'quantity')
            ->withSum('inventories as reserved', 'reserved_quantity')
            ->get()
            ->map(function (ProductVariant $variant) {
                $available = max(0, (int) $variant->on_hand - (int) $variant->reserved);

                return [
                    'product' => $variant->product?->name,
                    'pack' => $variant->name,
                    'sku' => $variant->sku,
                    'available' => $available,
                    'low' => $available < VendorStockOverview::LOW_STOCK,
                    'listing' => self::statusLabel($variant->product?->status),
                ];
            })
            ->sortBy('available')
            ->values()
            ->all();
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'pending_review' => 'In review',
            'active' => 'Live',
            'inactive' => 'Paused',
            default => 'Changes requested',
        };
    }

    private function profile(Vendor $vendor): array
    {
        $vendor->loadMissing('city');

        return [
            'id' => $vendor->id,
            'name' => $vendor->name,
            'legal_name' => $vendor->legal_name,
            'phone' => $vendor->phone,
            'email' => $vendor->email,
            'city' => $vendor->city?->name,
            'verification_status' => $vendor->verification_status?->value,
            'verification_label' => $vendor->verification_status?->label(),
            'approved' => $vendor->isApproved(),
            'rejection_reason' => $vendor->rejection_reason,
        ];
    }

    private function vendor(Request $request): Vendor
    {
        return $request->user();
    }
}
