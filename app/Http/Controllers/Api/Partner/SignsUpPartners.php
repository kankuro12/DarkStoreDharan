<?php

namespace App\Http\Controllers\Api\Partner;

use App\Filament\Shared\PhoneOtpFields;
use App\Models\City;
use App\Services\Auth\OtpService;
use App\Services\Sms\SmsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * In-app sign-up for vendors and riders: the same phone + texted code check as the web register
 * pages (RiderRegister / VendorRegister), creating a draft account that then goes through KYC.
 */
trait SignsUpPartners
{
    /** @param class-string<Model> $model */
    protected function sendSignupCode(Request $request, string $model, string $purpose): JsonResponse
    {
        $phone = $this->signupPhone($request, $model);
        $result = app(OtpService::class)->issue($phone, $purpose);

        return response()->json(
            ['success' => $result['success'], 'message' => $result['message'], 'retry_after' => $result['retry_after'] ?? null],
            $result['success'] ? 200 : 429,
        );
    }

    /** Normalised phone, or a validation error if it's not a Nepali mobile or already has an account. */
    protected function signupPhone(Request $request, string $model): string
    {
        $request->validate(['phone' => 'required|string|max:20']);
        $phone = SmsService::normalize((string) $request->input('phone'));

        if (! preg_match(PhoneOtpFields::NEPALI_MOBILE, $phone)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid 10-digit Nepali mobile number (98/97/96...).']);
        }

        if ($model::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'An account with this mobile number already exists. Please sign in.']);
        }

        return $phone;
    }

    protected function assertSignupCode(string $phone, ?string $code, string $purpose): void
    {
        if (! app(OtpService::class)->verify($phone, $purpose, (string) $code)) {
            throw ValidationException::withMessages(['otp_code' => 'That code is invalid or has expired. Request a new one.']);
        }
    }

    /** @return list<array{id: int, name: string}> */
    protected function activeCities(): array
    {
        return City::where('status', 'active')->orderBy('name')->get(['id', 'name'])->toArray();
    }

    /** @param class-string<\BackedEnum> $enum */
    protected function enumOptions(string $enum): array
    {
        return array_map(fn ($case) => ['value' => $case->value, 'label' => $case->getLabel()], $enum::cases());
    }
}
