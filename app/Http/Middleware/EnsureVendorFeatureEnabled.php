<?php

namespace App\Http\Middleware;

use App\Services\Vendor\VendorFeatureService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Blocks the /vendor portal and /api/vendor/* routes when the vendor module is disabled by a Super Admin. */
class EnsureVendorFeatureEnabled
{
    public function __construct(protected VendorFeatureService $vendorFeature) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->vendorFeature->isEnabled()) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vendor portal is currently disabled.',
                ], 404);
            }

            abort(404);
        }

        return $next($request);
    }
}
