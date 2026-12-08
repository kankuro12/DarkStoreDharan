<?php

namespace App\Http\Controllers\Api\Partner;

use App\Services\Sms\SmsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Phone-or-email + password sign-in for the vendor and rider apps (same rule as the web panel login). */
trait IssuesAppTokens
{
    /**
     * @param  class-string<Model>  $model
     * @return array{0: Model, 1: string}
     */
    protected function issueToken(Request $request, string $model, string $ability): array
    {
        $data = $request->validate([
            'login' => 'required|string|max:120',
            'password' => 'required|string|max:200',
            'device_name' => 'nullable|string|max:80',
        ]);

        $login = trim($data['login']);
        $party = str_contains($login, '@')
            ? $model::where('email', $login)->first()
            : $model::where('phone', SmsService::normalize($login))->first();

        if (! $party || ! Hash::check($data['password'], $party->password)) {
            throw ValidationException::withMessages(['login' => "That phone/email and password don't match an account."]);
        }

        if ($party->status === 'inactive') {
            throw ValidationException::withMessages(['login' => 'This account has been deactivated. Please contact DarkStore.']);
        }

        return [$party, $party->createToken($data['device_name'] ?? 'app', [$ability])->plainTextToken];
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['success' => true]);
    }

    protected function refuse(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
