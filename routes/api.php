<?php

use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\CityController;
use App\Http\Controllers\Api\HealthCheckController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\Partner\PartnerAccountController;
use App\Http\Controllers\Api\Partner\RiderController;
use App\Http\Controllers\Api\Partner\VendorController;
use App\Http\Controllers\Api\PaymentCallbackController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

// Cities & Delivery Zones
Route::get('/cities', [CityController::class, 'index']);
Route::get('/cities/{city}', [CityController::class, 'show']);

// Categories & Catalog (City-Scoped)
Route::get('/categories', [ProductController::class, 'categories']);
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{slug}', [ProductController::class, 'show']);

// Cart & City Switch Revalidation
Route::prefix('cart')->group(function () {
    Route::get('/', [CartController::class, 'index']);
    Route::post('/items', [CartController::class, 'addItem']);
    Route::patch('/items/{variantId}', [CartController::class, 'updateItem']);
    Route::delete('/items/{variantId}', [CartController::class, 'removeItem']);
    Route::post('/change-city', [CartController::class, 'changeCity']);
    Route::post('/coupon', [CartController::class, 'applyCoupon']);
    Route::delete('/coupon', [CartController::class, 'removeCoupon']);
});

// Checkout Validation & Orders
Route::post('/checkout/validate', [CheckoutController::class, 'validateCheckout']);
Route::post('/orders', [CheckoutController::class, 'placeOrder']);

// Bound by the unguessable order_number (like the web tracking link), never the sequential id,
// so these unauthenticated endpoints can't be enumerated to read or cancel other customers' orders.
Route::prefix('orders')->group(function () {
    Route::get('/{order:order_number}', [OrderController::class, 'show']);
    Route::post('/{order:order_number}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:10,1');
    Route::get('/{order:order_number}/tracking', [OrderController::class, 'tracking']);
});

// Payment Gateways Callback & Webhook Verification
Route::post('/payments/callback', [PaymentCallbackController::class, 'handleCallback'])->middleware('throttle:60,1');

// System Health & Observability (§44, §46)
Route::get('/health', [HealthCheckController::class, 'index']);

// Rider app (token sign-in; same rules as the /rider panel)
Route::prefix('rider')->controller(RiderController::class)->group(function () {
    Route::post('/login', 'login')->middleware('throttle:10,1');
    Route::get('/signup/options', 'signupOptions');
    Route::post('/signup/code', 'signupCode')->middleware('throttle:5,1'); // per IP, on top of OtpService's per-phone limit
    Route::post('/signup', 'signup')->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'app.account:rider'])->group(function () {
        Route::get('/me', 'me');
        Route::post('/logout', 'logout');
        // Suspended riders may still finish bags already in their hands (the service enforces it).
        Route::get('/deliveries', 'deliveries');
        Route::post('/deliveries/{order}/{step}', 'step')
            ->whereNumber('order')->whereIn('step', ['picked-up', 'out-for-delivery', 'delivered', 'failed']);
    });

    Route::middleware(['auth:sanctum', 'app.account:rider,approved'])->group(function () {
        Route::post('/availability', 'availability');
        Route::get('/offers', 'offers');
        Route::post('/offers/{order}/accept', 'accept');
        Route::post('/offers/{order}/decline', 'decline');
        Route::get('/history', 'history');
    });
});

// Vendor app (token sign-in; same rules as the /vendor panel, never any customer data)
Route::prefix('vendor')->middleware('vendor.enabled')->controller(VendorController::class)->group(function () {
    Route::post('/login', 'login')->middleware('throttle:10,1');
    Route::get('/signup/options', 'signupOptions');
    Route::post('/signup/code', 'signupCode')->middleware('throttle:5,1'); // per IP, on top of OtpService's per-phone limit
    Route::post('/signup', 'signup')->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'app.account:vendor'])->group(function () {
        Route::get('/me', 'me');
        Route::post('/logout', 'logout');
    });

    Route::middleware(['auth:sanctum', 'app.account:vendor,approved'])->group(function () {
        Route::get('/dashboard', 'dashboard');
        Route::get('/catalog-options', 'options');
        Route::get('/products', 'products');
        Route::post('/products', 'store');
        Route::get('/products/{product}', 'product')->whereNumber('product');
        Route::put('/products/{product}', 'update')->whereNumber('product');
        Route::get('/sales', 'sales');
    });
});

// Vendor and rider account self-service, identical for both apps: verification, documents, password, location.
foreach (['rider', 'vendor'] as $kind) {
    $routeGroup = Route::prefix($kind)->controller(PartnerAccountController::class);

    if ($kind === 'vendor') {
        $routeGroup = $routeGroup->middleware('vendor.enabled');
    }

    $routeGroup->group(function () use ($kind) {
        Route::post('/password/code', 'passwordCode')->defaults('kind', $kind)->middleware('throttle:5,1');
        Route::post('/password/reset', 'passwordReset')->defaults('kind', $kind)->middleware('throttle:10,1');

        Route::middleware(['auth:sanctum', "app.account:$kind"])->group(function () {
            Route::get('/support', 'support');
            Route::post('/password/change', 'changePassword');
            Route::get('/verification', 'verification');
            Route::put('/verification/profile', 'saveProfile');
            Route::post('/verification/documents/{type}', 'uploadDocument');
            Route::get('/verification/documents/{type}/{side}', 'documentFile')->whereIn('side', ['front', 'back']);
            Route::post('/verification/submit', 'submit');
            Route::get('/location', 'location');
            Route::post('/location', 'requestLocation');
        });
    });
}
