<?php

namespace App\Http\Middleware;

use App\Models\DeliveryAgent;
use App\Models\Vendor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the vendor and rider app APIs after `auth:sanctum`: the token must belong to the right kind
 * of account, the account must not be deactivated, and (with `approved`) KYC must be approved, the
 * same gate EnsureVendorApproved / EnsureRiderApproved put on the web panels.
 *
 * Usage: `app.account:rider` or `app.account:vendor,approved`.
 */
class EnsureAppAccount
{
    private const MODELS = ['rider' => DeliveryAgent::class, 'vendor' => Vendor::class];

    public function handle(Request $request, Closure $next, string $kind, ?string $approved = null): Response
    {
        $party = $request->user();
        $model = self::MODELS[$kind] ?? null;

        if (! $model || ! $party instanceof $model || ! $party->tokenCan($kind)) {
            return response()->json(['success' => false, 'message' => 'Please sign in again.'], 401);
        }

        if ($party->status === 'inactive') {
            $party->currentAccessToken()?->delete();

            return response()->json(['success' => false, 'message' => 'This account has been deactivated. Please contact DarkStore.'], 401);
        }

        if ($approved === 'approved' && ! $party->isApproved()) {
            return response()->json([
                'success' => false,
                'code' => 'not_approved',
                'message' => 'Your account is waiting for DarkStore approval.',
            ], 403);
        }

        return $next($request);
    }
}
