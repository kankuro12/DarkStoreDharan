<?php

namespace App\Http\Controllers\Api\Partner;

use App\Enums\KycDocumentStatus;
use App\Enums\KycDocumentType;
use App\Enums\LocationChangeStatus;
use App\Exceptions\VerificationException;
use App\Filament\Shared\KycFormSchemas;
use App\Filament\Shared\PhoneOtpFields;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\DeliveryAgent;
use App\Models\Setting;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Services\Auth\OtpService;
use App\Services\Sms\SmsService;
use App\Services\Verification\LocationChangeService;
use App\Services\Verification\PartnerKycSpec;
use App\Services\Verification\VerificationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Everything about a vendor's or rider's own account that used to need the website: verification
 * (details, documents, submit), viewing their documents, password reset and location changes.
 * Shared by /api/vendor/* and /api/rider/*; the signed-in account decides which rules apply.
 */
class PartnerAccountController extends Controller
{
    // ---------------------------------------------------------------- verification

    public function verification(Request $request): JsonResponse
    {
        return response()->json($this->verificationPayload($this->party($request)));
    }

    public function saveProfile(Request $request): JsonResponse
    {
        $party = $this->party($request);
        $spec = new PartnerKycSpec($party);

        if (! $spec->profileEditable()) {
            return $this->refuse('Your details are locked while DarkStore reviews them. Contact us if something is wrong.', 403);
        }

        $data = $request->validate($spec->profileRules());
        $data = Arr::only($data, array_keys($request->all()));

        if (isset($data['bank_account_number'])) {
            $data['bank_account_number'] = trim($data['bank_account_number']);
        }

        $party->update($data);

        return response()->json($this->verificationPayload($party->fresh()));
    }

    public function uploadDocument(Request $request, string $type): JsonResponse
    {
        $party = $this->party($request);
        $spec = new PartnerKycSpec($party);
        $docType = KycDocumentType::tryFrom($type);
        $item = $docType ? $this->documentItem($spec, $docType) : null;

        if (! $item) {
            return $this->refuse('That document is not part of your verification.', 404);
        }

        if (! $spec->documentEditable($docType)) {
            return $this->refuse('This document is locked while it is being reviewed.', 403);
        }

        $file = ['required', 'file', 'mimetypes:'.implode(',', KycFormSchemas::FILE_TYPES), 'max:'.KycFormSchemas::MAX_UPLOAD_KB];
        $rules = [
            'file_front' => $file,
            'file_back' => $item['needs_back'] ? $file : 'prohibited',
            'document_number' => isset($item['number_label']) ? $spec->document_number_rule($docType) : 'nullable',
            'expires_on' => $item['needs_expiry'] ? ['required', 'date', 'after:today'] : 'nullable',
        ];
        if ($docType === KycDocumentType::PanCertificate && isset($item['number_label'])) {
            $rules['document_number'] = ['required', 'regex:/^\d{9}$/'];
        }

        foreach ($item['extra'] as $extra) {
            $rules[$extra['key']] = match (true) {
                $extra['type'] === 'date' => [$extra['required'] ? 'required' : 'nullable', 'date', 'before_or_equal:today'],
                isset($extra['options']) => [$extra['required'] ? 'required' : 'nullable', Rule::in(array_column($extra['options'], 'value'))],
                $extra['key'] === 'fiscal_year' => ['nullable', 'regex:/^\d{4}\/\d{2}$/'],
                default => [$extra['required'] ? 'required' : 'nullable', 'string', 'max:100'],
            };
        }

        $data = $request->validate($rules, [
            'expires_on.after' => 'This document has already expired. Renew it before applying.',
            'file_front.max' => 'Each file must be under 5 MB.',
            'file_back.max' => 'Each file must be under 5 MB.',
            'file_front.mimetypes' => 'Upload a photo (JPG/PNG) or a PDF.',
            'file_back.mimetypes' => 'Upload a photo (JPG/PNG) or a PDF.',
        ], [
            'file_front' => $item['needs_back'] ? 'front side' : 'photo',
            'file_back' => 'back side',
            'document_number' => 'document number',
            'expires_on' => 'valid until date',
            'issuing_authority' => $docType === KycDocumentType::Citizenship ? 'issuing district' : 'insurance company',
            'license_category' => 'license category',
            'vehicle_registration_number' => 'vehicle registration number',
        ]);

        $dir = 'kyc/'.$party->getMorphClass().'/'.$party->getKey();
        $attributes = [
            'file_front' => $request->file('file_front')->store($dir, 'local'),
            'file_back' => $request->hasFile('file_back') ? $request->file('file_back')->store($dir, 'local') : null,
            'document_number' => $data['document_number'] ?? null,
            'issuing_authority' => $data['issuing_authority'] ?? null,
            'issued_on' => $data['issued_on'] ?? null,
            'expires_on' => $data['expires_on'] ?? null,
            'meta' => array_filter([
                'license_category' => $data['license_category'] ?? null,
                'vehicle_registration_number' => isset($data['vehicle_registration_number']) ? strtoupper(trim($data['vehicle_registration_number'])) : null,
                'fiscal_year' => $data['fiscal_year'] ?? null,
            ], fn ($v) => filled($v)) ?: null,
        ];

        // Vendors enter PAN and registration once as business details; copy them onto the documents.
        if ($party instanceof Vendor) {
            if ($docType === KycDocumentType::PanCertificate) {
                $attributes['document_number'] = $party->pan_number;
            }
            if (in_array($docType, [KycDocumentType::CompanyRegistration, KycDocumentType::FirmRegistration], true)) {
                $attributes['document_number'] = $party->registration_number;
                $attributes['issuing_authority'] = $party->registration_authority;
            }
        }

        $party->upsertKycDocument($docType, $attributes);
        $party->unsetRelation('kycDocuments');

        return response()->json($this->verificationPayload($party->fresh()));
    }

    /** The account's own uploaded file, so the app can show what was sent. */
    public function documentFile(Request $request, string $type, string $side): StreamedResponse|JsonResponse
    {
        $doc = $this->party($request)->kycDocuments()->where('type', $type)->first();
        $path = $side === 'back' ? $doc?->file_back : $doc?->file_front;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            return $this->refuse('File not found.', 404);
        }

        return Storage::disk('local')->response($path);
    }

    public function submit(Request $request): JsonResponse
    {
        $party = $this->party($request);
        $spec = new PartnerKycSpec($party);

        if (! $party->verification_status->isEditable()) {
            return $this->refuse('Your application has already been sent for review.', 409);
        }

        $request->validate(['agreement' => 'accepted'], ['agreement.accepted' => 'Please read and accept the agreement.']);

        $values = $spec->values();
        $missing = [...$spec->missingFields($values), ...$spec->missingDocuments($values)];
        if ($missing !== []) {
            return response()->json([
                'success' => false,
                'message' => 'A few things are still missing: '.implode(', ', array_slice($missing, 0, 3)).(count($missing) > 3 ? ' and more.' : '.'),
                'missing' => $missing,
            ], 422);
        }

        try {
            app(VerificationService::class)->submit($party, (string) config('kyc.agreement_version'), (string) $request->ip());
        } catch (VerificationException $e) {
            return $this->refuse($e->getMessage());
        }

        return response()->json($this->verificationPayload($party->fresh()));
    }

    private function verificationPayload(Model $party): array
    {
        $party->loadMissing('kycDocuments');
        $spec = new PartnerKycSpec($party);
        $values = $spec->values();

        return [
            'status' => $party->verification_status->value,
            'status_label' => $party->verification_status->label(),
            'approved' => $party->isApproved(),
            'rejection_reason' => $party->rejection_reason,
            'profile_editable' => $spec->profileEditable(),
            'can_submit' => $party->verification_status->isEditable(),
            'submitted_at' => $party->submitted_at?->toIso8601String(),
            'values' => $values,
            'sections' => $spec->sections(),
            'districts' => config('nepal.districts'),
            'agreement' => $spec->agreement(),
            'missing_fields' => $spec->missingFields($values),
            'missing_documents' => $spec->missingDocuments($values),
            'renewable' => $party->renewableDocuments()->map(fn ($doc) => $doc->type->value)->values(),
        ];
    }

    private function documentItem(PartnerKycSpec $spec, KycDocumentType $type): ?array
    {
        foreach ($spec->sections() as $section) {
            foreach ($section['items'] as $item) {
                if (($item['kind'] ?? null) === 'document' && $item['type'] === $type->value) {
                    return $item;
                }
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- password reset (signed out)

    public function passwordCode(Request $request, string $kind): JsonResponse
    {
        $request->validate(['phone' => 'required|string|max:20']);
        $phone = SmsService::normalize((string) $request->input('phone'));
        $model = $this->model($kind);

        if (! preg_match(PhoneOtpFields::NEPALI_MOBILE, $phone)) {
            throw ValidationException::withMessages(['phone' => 'Enter your 10-digit mobile number.']);
        }

        // Same answer whether or not the number has an account, so numbers can't be probed.
        if ($model::where('phone', $phone)->where('status', '!=', 'inactive')->exists()) {
            $result = app(OtpService::class)->issue($phone, "{$kind}_password_reset");
            if (! $result['success']) {
                return $this->refuse($result['message'], 429);
            }
        }

        return response()->json(['success' => true, 'message' => 'If that number has an account, we have texted it a code.']);
    }

    public function passwordReset(Request $request, string $kind): JsonResponse
    {
        $data = $request->validate([
            'phone' => 'required|string|max:20',
            'otp_code' => 'required|string|size:6',
            'password' => ['required', 'confirmed', Password::default()],
        ]);
        $phone = SmsService::normalize($data['phone']);
        $party = $this->model($kind)::where('phone', $phone)->first();

        if (! $party || ! app(OtpService::class)->verify($phone, "{$kind}_password_reset", $data['otp_code'])) {
            throw ValidationException::withMessages(['otp_code' => 'That code is invalid or has expired. Request a new one.']);
        }

        $party->update(['password' => $data['password']]);
        $party->tokens()->delete(); // sign out other phones

        return response()->json(['success' => true, 'message' => 'Password changed. Sign in with your new password.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $party = $this->party($request);
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'confirmed', Password::default()],
        ]);

        if (! \Illuminate\Support\Facades\Hash::check($data['current_password'], $party->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is not right.']);
        }

        $party->update(['password' => $data['password']]);
        $party->tokens()->where('id', '!=', $party->currentAccessToken()->id)->delete();

        return response()->json(['success' => true, 'message' => 'Password changed.']);
    }

    // ---------------------------------------------------------------- location change

    public function location(Request $request): JsonResponse
    {
        $party = $this->party($request);
        $fields = $party->locationAttributes();
        $current = Arr::only($party->attributesToArray(), $fields);

        return response()->json([
            'current' => $current,
            'cities' => City::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'hubs' => $party instanceof DeliveryAgent
                ? Warehouse::where('status', 'active')->with('cities:id')->orderBy('name')->get()->map(fn ($w) => [
                    'id' => $w->id, 'name' => $w->name, 'city_ids' => $w->cities->pluck('id'),
                ])
                : [],
            'provinces' => config('nepal.provinces'),
            'districts' => config('nepal.districts'),
            'can_request' => $party->isApproved() && ! $party->locationChangeRequests()->where('status', LocationChangeStatus::Pending)->exists(),
            'requests' => $party->locationChangeRequests()->latest()->limit(5)->get()->map(fn ($r) => [
                'status' => $r->status->value,
                'proposed' => $r->proposed,
                'reason' => $r->reason,
                'note' => $r->review_note ?? null,
                'created_at' => $r->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function requestLocation(Request $request): JsonResponse
    {
        $party = $this->party($request);
        $rider = $party instanceof DeliveryAgent;

        $data = $request->validate([
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('status', 'active')],
            'reason' => 'required|string|max:500',
            ...($rider ? [
                'home_warehouse_id' => 'required|integer|exists:warehouses,id',
                'base_latitude' => 'required|numeric|between:26.3,30.5',
                'base_longitude' => 'required|numeric|between:80,88.3',
            ] : [
                'pickup_province' => ['required', Rule::in(config('nepal.provinces'))],
                'pickup_district' => 'required|string|max:60',
                'pickup_municipality' => 'required|string|max:120',
                'pickup_ward' => 'required|integer|between:1,35',
                'pickup_tole' => 'nullable|string|max:120',
                'pickup_latitude' => 'required|numeric|between:26.3,30.5',
                'pickup_longitude' => 'required|numeric|between:80,88.3',
            ]),
        ]);

        try {
            app(LocationChangeService::class)->request($party, Arr::except($data, 'reason'), $data['reason']);
        } catch (VerificationException $e) {
            return $this->refuse($e->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Request sent. We will let you know by SMS.']);
    }

    // ---------------------------------------------------------------- help

    public function support(): JsonResponse
    {
        return response()->json([
            'contact' => Setting::get('contact_page_content', 'Contact us at support@darkstore.np.'),
        ]);
    }

    // ---------------------------------------------------------------- helpers

    private function party(Request $request): Model
    {
        return $request->user();
    }

    /** @return class-string<Model> */
    private function model(string $kind): string
    {
        return $kind === 'vendor' ? Vendor::class : DeliveryAgent::class;
    }

    private function refuse(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
