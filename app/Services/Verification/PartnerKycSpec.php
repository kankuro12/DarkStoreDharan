<?php

namespace App\Services\Verification;

use App\Enums\BusinessType;
use App\Enums\KycDocumentStatus;
use App\Enums\KycDocumentType;
use App\Enums\PayoutMethod;
use App\Enums\VerificationStatus;
use App\Filament\Shared\KycFormSchemas;
use App\Filament\Shared\PhoneOtpFields;
use App\Models\DeliveryAgent;
use App\Models\KycDocument;
use App\Models\Vendor;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * The KYC wizard (RiderOnboarding / VendorOnboarding) described as data, so the vendor and rider apps
 * can render the same steps, and the API can validate and save with the same rules.
 *
 * A section item is one of:
 *   field:    ['kind' => 'field', 'key', 'label', 'type' (text|int|number|date|select|toggle|phone|latlng), 'required', 'options'?, 'show_if'?]
 *   choice:   ['kind' => 'choice', 'key', 'label', 'options'] (e.g. citizenship or national ID; not stored)
 *   document: ['kind' => 'document', 'type', 'required', 'description'?, 'extra' => [fields stored on the document], 'ask_number', 'show_if'?]
 * show_if: ['key' => field, 'in' => [values]] — evaluated against the current values.
 */
class PartnerKycSpec
{
    public function __construct(private readonly Model $party) {}

    public function isRider(): bool
    {
        return $this->party instanceof DeliveryAgent;
    }

    /** Party columns the applicant may write while in Draft (same lists as the onboarding pages). */
    public function profileFields(): array
    {
        return $this->isRider()
            ? [
                'name', 'date_of_birth', 'gender',
                'perm_province', 'perm_district', 'perm_municipality', 'perm_ward', 'perm_tole',
                'temp_province', 'temp_district', 'temp_municipality', 'temp_ward', 'temp_tole',
                'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone',
                'home_warehouse_id', 'base_latitude', 'base_longitude',
                'payout_method', 'bank_name', 'bank_account_name', 'bank_account_number', 'wallet_id',
            ]
            : [
                'legal_name', 'trade_name', 'business_type', 'registration_number', 'registration_authority',
                'pan_number', 'vat_registered', 'sells_food', 'authorized_person_name', 'authorized_person_designation',
                'pickup_province', 'pickup_district', 'pickup_municipality', 'pickup_ward', 'pickup_tole',
                'pickup_latitude', 'pickup_longitude',
                'payout_method', 'bank_name', 'bank_account_name', 'bank_account_number', 'wallet_id',
            ];
    }

    public function metaFields(): array
    {
        return $this->isRider() ? ['license_category', 'vehicle_registration_number'] : ['fiscal_year'];
    }

    public function agreement(): string
    {
        return (string) config($this->isRider() ? 'kyc.rider_agreement' : 'kyc.vendor_agreement');
    }

    /** Current values, including the identity choice derived from the uploaded document. */
    public function values(): array
    {
        $values = [];
        foreach ($this->profileFields() as $field) {
            $value = $this->party->getAttribute($field);
            $values[$field] = $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value);
        }
        foreach (['vat_registered', 'sells_food'] as $flag) {
            if (array_key_exists($flag, $values)) {
                $values[$flag] = (bool) $values[$flag];
            }
        }
        $values['identity_document'] = $this->party->kycDocuments->contains('type', KycDocumentType::NationalId) ? 'national_id' : 'citizenship';

        return $values;
    }

    public function sections(): array
    {
        return $this->isRider() ? $this->riderSections() : $this->vendorSections();
    }

    // ------------------------------------------------------------------ rider

    private function riderSections(): array
    {
        /** @var DeliveryAgent $rider */
        $rider = $this->party;
        $motorized = (bool) $rider->vehicle_type?->isMotorized();

        $sections = [
            ['title' => 'Personal details', 'items' => [
                $this->field('name', 'Full name (as on citizenship)'),
                $this->field('date_of_birth', 'Date of birth (AD)', 'date', hint: 'You must be at least 18.'),
                $this->field('gender', 'Gender', 'select', options: $this->opts(['male' => 'Male', 'female' => 'Female', 'other' => 'Other'])),
                ...$this->address('perm', 'Permanent address', true),
                ...$this->address('temp', 'Temporary address (if different)', false),
                ['kind' => 'heading', 'label' => 'Emergency contact'],
                $this->field('emergency_contact_name', 'Emergency contact name'),
                $this->field('emergency_contact_relation', 'Relation'),
                $this->field('emergency_contact_phone', 'Emergency contact mobile', 'phone'),
            ]],
            ['title' => 'Identity', 'items' => [
                $this->document(KycDocumentType::ProfilePhoto, true, 'A clear, recent selfie with your face fully visible.'),
                ...$this->identity('Identity document'),
                $this->document(KycDocumentType::PoliceClearance, false, 'Optional, but speeds up approval.', [
                    $this->field('issued_on', 'Issue date (AD)', 'date', required: false),
                ]),
            ]],
        ];

        if ($motorized) {
            $sections[] = ['title' => 'Vehicle', 'items' => [
                $this->document(KycDocumentType::DrivingLicense, true, null, [
                    $this->field('license_category', 'License category', 'select', options: $this->opts(array_combine(
                        $rider->vehicle_type->acceptedLicenseCategories(),
                        $rider->vehicle_type->acceptedLicenseCategories(),
                    ))),
                ]),
                $this->document(KycDocumentType::VehicleBluebook, true, 'Upload the owner details page (front) and the latest tax renewal page (back).', [
                    $this->field('vehicle_registration_number', 'Vehicle registration number (e.g. KO 1 PA 1234)'),
                ]),
                $this->document(KycDocumentType::VehicleInsurance, true, 'Third-party insurance is mandatory in Nepal.', [
                    $this->field('issuing_authority', 'Insurance company'),
                ]),
            ]];
        }

        $hubs = Warehouse::where('status', 'active')
            ->whereHas('cities', fn ($q) => $q->whereKey($rider->city_id))
            ->orderBy('name')->pluck('name', 'id')->all();

        $sections[] = ['title' => 'Hub & payout', 'items' => [
            $this->field('home_warehouse_id', 'Home hub', 'select', options: $this->opts($hubs), hint: 'The dark store you will pick up orders from.'),
            $this->field('base', 'Where you usually start from', 'latlng', hint: 'Stand where you usually wait for orders and tap Use my location.'),
            ...$this->payout(),
            $this->document(KycDocumentType::BankProof, true, 'A cancelled cheque or a bank letter showing the account holder name and number.', showIf: ['key' => 'payout_method', 'in' => ['bank']]),
        ]];

        return $sections;
    }

    // ------------------------------------------------------------------ vendor

    private function vendorSections(): array
    {
        $company = array_values(array_map(fn ($t) => $t->value, array_filter(BusinessType::cases(), fn ($t) => $t->registrationDocument() === KycDocumentType::CompanyRegistration)));
        $firm = array_values(array_map(fn ($t) => $t->value, array_filter(BusinessType::cases(), fn ($t) => $t->registrationDocument() === KycDocumentType::FirmRegistration)));

        return [
            ['title' => 'Business', 'items' => [
                $this->field('legal_name', 'Registered business name'),
                $this->field('trade_name', 'Trade / brand name (internal only)', required: false),
                $this->field('business_type', 'Business type', 'select', options: array_map(fn ($t) => ['value' => $t->value, 'label' => $t->getLabel()], BusinessType::cases())),
                $this->field('registration_number', 'Registration number'),
                $this->field('registration_authority', 'Registered at', hint: 'Office of the Company Registrar / Department of Commerce / Cottage & Small Industries office'),
                $this->field('pan_number', 'PAN (9 digits)', 'int'),
                $this->field('vat_registered', 'VAT registered (your VAT number is your PAN)', 'toggle', required: false),
                $this->field('sells_food', 'We supply food items (DFTQC license needed)', 'toggle', required: false),
            ]],
            ['title' => 'Business documents', 'items' => [
                $this->document(KycDocumentType::PanCertificate, true, null, askNumber: false),
                $this->document(KycDocumentType::CompanyRegistration, true, null, askNumber: false, showIf: ['key' => 'business_type', 'in' => $company]),
                $this->document(KycDocumentType::FirmRegistration, true, null, askNumber: false, showIf: ['key' => 'business_type', 'in' => $firm]),
                $this->document(KycDocumentType::VatCertificate, true, null, showIf: ['key' => 'vat_registered', 'in' => [true]]),
                $this->document(KycDocumentType::FoodLicense, true, null, showIf: ['key' => 'sells_food', 'in' => [true]]),
                $this->document(KycDocumentType::TaxClearance, false, 'Optional for new businesses; required at your first renewal.', [
                    $this->field('fiscal_year', 'Fiscal year (BS, e.g. 2082/83)', required: false),
                ]),
            ]],
            ['title' => 'Authorized person', 'items' => [
                $this->field('authorized_person_name', 'Full name (as on citizenship)'),
                $this->field('authorized_person_designation', 'Designation'),
                ...$this->identity('Identity document of the authorized person'),
            ]],
            ['title' => 'Pickup location', 'description' => 'Where DarkStore collects your goods. Changing it later needs approval.', 'items' => [
                ...$this->address('pickup', 'Pickup address', true),
                $this->field('pickup', 'Pickup point on the map', 'latlng', hint: 'Stand at your pickup point and tap Use my location.'),
            ]],
            ['title' => 'Payout', 'items' => [
                ...$this->payout(),
                $this->document(KycDocumentType::BankProof, true, 'A cancelled cheque or a bank letter showing the account holder name and number.'),
            ]],
        ];
    }

    // ------------------------------------------------------------------ building blocks

    private function field(string $key, string $label, string $type = 'text', bool $required = true, ?array $options = null, ?string $hint = null, ?array $showIf = null): array
    {
        return array_filter(compact('key', 'label', 'type', 'required', 'options', 'hint') + ['kind' => 'field', 'show_if' => $showIf], fn ($v) => $v !== null);
    }

    private function opts(array $map): array
    {
        return array_map(fn ($value, $label) => ['value' => (string) $value, 'label' => (string) $label], array_keys($map), $map);
    }

    private function address(string $prefix, string $title, bool $required): array
    {
        return [
            ['kind' => 'heading', 'label' => $title],
            $this->field("{$prefix}_province", 'Province', 'select', $required, $this->opts(array_combine(config('nepal.provinces'), config('nepal.provinces')))),
            $this->field("{$prefix}_district", 'District', 'district', $required) + ['depends_on' => "{$prefix}_province"],
            $this->field("{$prefix}_municipality", 'Municipality / Rural municipality', 'text', $required),
            $this->field("{$prefix}_ward", 'Ward no.', 'int', $required),
            $this->field("{$prefix}_tole", 'Tole / Street', 'text', false),
        ];
    }

    private function payout(): array
    {
        return [
            $this->field('payout_method', 'How should we pay you?', 'select', options: array_map(fn ($m) => ['value' => $m->value, 'label' => $m->getLabel()], PayoutMethod::cases())),
            $this->field('bank_name', 'Bank', 'select', options: $this->opts(array_combine(config('nepal.banks'), config('nepal.banks'))), showIf: ['key' => 'payout_method', 'in' => ['bank']]),
            $this->field('bank_account_name', 'Account holder name (must match your legal name)', showIf: ['key' => 'payout_method', 'in' => ['bank']]),
            $this->field('bank_account_number', 'Account number', showIf: ['key' => 'payout_method', 'in' => ['bank']]),
            $this->field('wallet_id', 'eSewa / Khalti ID (mobile number)', 'phone', showIf: ['key' => 'payout_method', 'in' => ['wallet']]),
        ];
    }

    private function identity(string $label): array
    {
        return [
            ['kind' => 'choice', 'key' => 'identity_document', 'label' => $label, 'options' => [
                ['value' => 'citizenship', 'label' => KycDocumentType::Citizenship->label()],
                ['value' => 'national_id', 'label' => KycDocumentType::NationalId->label()],
            ]],
            $this->document(KycDocumentType::Citizenship, true, null, [
                $this->field('issuing_authority', 'Issuing district', 'select', options: $this->opts(collect(config('nepal.districts'))->flatten()->sort()->mapWithKeys(fn ($d) => [$d => $d])->all())),
                $this->field('issued_on', 'Issue date (AD)', 'date', required: false),
            ], showIf: ['key' => 'identity_document', 'in' => ['citizenship']]),
            $this->document(KycDocumentType::NationalId, true, null, showIf: ['key' => 'identity_document', 'in' => ['national_id']]),
        ];
    }

    private function document(KycDocumentType $type, bool $required, ?string $description = null, array $extra = [], bool $askNumber = true, ?array $showIf = null): array
    {
        $doc = $this->party->kycDocuments->firstWhere('type', $type);

        return array_filter([
            'kind' => 'document',
            'type' => $type->value,
            'label' => $type->label(),
            'description' => $description,
            'required' => $required,
            'needs_back' => $type->needsBack(),
            'number_label' => $askNumber && $type->needsNumber()
                ? match ($type) {
                    KycDocumentType::NationalId => 'National ID number (NIN, 10 digits)',
                    KycDocumentType::PanCertificate => 'PAN (9 digits)',
                    default => 'Document number',
                }
                : null,
            'needs_expiry' => $type->needsExpiry(),
            'extra' => $extra,
            'show_if' => $showIf,
            'editable' => $this->documentEditable($type),
            'uploaded' => $doc ? [
                'status' => $doc->status->value,
                'rejection_reason' => $doc->rejection_reason,
                'has_back' => filled($doc->file_back),
                'front_is_pdf' => str_ends_with(strtolower((string) $doc->file_front), '.pdf'),
                'back_is_pdf' => str_ends_with(strtolower((string) $doc->file_back), '.pdf'),
                'expires_on' => $doc->expires_on?->toDateString(),
                'issued_on' => $doc->issued_on?->toDateString(),
                'issuing_authority' => $doc->issuing_authority,
                'meta' => $doc->meta,
                // Only the last 4 characters of the (encrypted) number are shown back.
                'number_hint' => filled($doc->document_number) ? '••••'.substr((string) $doc->document_number, -4) : null,
            ] : null,
        ], fn ($v) => $v !== null);
    }

    // ------------------------------------------------------------------ rules

    public function profileEditable(): bool
    {
        return $this->party->verification_status === VerificationStatus::Draft;
    }

    /** Same per-document rule as KycOnboardingPage::documentEditable. */
    public function documentEditable(KycDocumentType $type): bool
    {
        return match ($this->party->verification_status) {
            VerificationStatus::Draft => true,
            VerificationStatus::Approved => $this->party->renewableDocuments()->contains('type', $type),
            VerificationStatus::NeedsChanges => ! ($doc = $this->party->kycDocuments->firstWhere('type', $type))
                || in_array($doc->status, [KycDocumentStatus::Rejected, KycDocumentStatus::Expired], true),
            default => false,
        };
    }

    public static function visible(array $item, array $values): bool
    {
        if (! isset($item['show_if'])) {
            return true;
        }

        $current = $values[$item['show_if']['key']] ?? null;

        return in_array($current, $item['show_if']['in'], false);
    }

    /** All visible field items, flattened. */
    public function fieldItems(array $values): array
    {
        $items = [];
        foreach ($this->sections() as $section) {
            foreach ($section['items'] as $item) {
                if (($item['kind'] ?? null) === 'field' && self::visible($item, $values)) {
                    $items[] = $item;
                }
            }
        }

        return $items;
    }

    /** @return list<array> visible document items */
    public function documentItems(array $values): array
    {
        $docs = [];
        foreach ($this->sections() as $section) {
            foreach ($section['items'] as $item) {
                if (($item['kind'] ?? null) === 'document' && self::visible($item, $values)) {
                    $docs[] = $item;
                }
            }
        }

        return $docs;
    }

    /** Validation rules for saving profile values (format only; completeness is checked on submit). */
    public function profileRules(): array
    {
        $panUnique = 'unique:vendors,pan_number,'.$this->party->getKey();

        $rules = [
            'name' => 'nullable|string|max:150',
            'date_of_birth' => 'nullable|date|before_or_equal:'.now()->subYears(18)->toDateString(),
            'gender' => 'nullable|in:male,female,other',
            'emergency_contact_name' => 'nullable|string|max:150',
            'emergency_contact_relation' => 'nullable|string|max:50',
            'emergency_contact_phone' => ['nullable', 'regex:'.PhoneOtpFields::NEPALI_MOBILE],
            'home_warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'base_latitude' => 'nullable|numeric|between:26.3,30.5',
            'base_longitude' => 'nullable|numeric|between:80,88.3',
            'legal_name' => 'nullable|string|max:200',
            'trade_name' => 'nullable|string|max:200',
            'business_type' => ['nullable', \Illuminate\Validation\Rule::enum(BusinessType::class)],
            'registration_number' => 'nullable|string|max:60',
            'registration_authority' => 'nullable|string|max:150',
            'pan_number' => ['nullable', 'regex:/^\d{9}$/', $panUnique],
            'vat_registered' => 'nullable|boolean',
            'sells_food' => 'nullable|boolean',
            'authorized_person_name' => 'nullable|string|max:150',
            'authorized_person_designation' => 'nullable|string|max:80',
            'pickup_latitude' => 'nullable|numeric|between:26.3,30.5',
            'pickup_longitude' => 'nullable|numeric|between:80,88.3',
            'payout_method' => ['nullable', \Illuminate\Validation\Rule::enum(PayoutMethod::class)],
            'bank_name' => ['nullable', \Illuminate\Validation\Rule::in(config('nepal.banks'))],
            'bank_account_name' => 'nullable|string|max:150',
            'bank_account_number' => ['nullable', 'regex:/^[0-9A-Za-z\-]{6,30}$/'],
            'wallet_id' => ['nullable', 'regex:'.PhoneOtpFields::NEPALI_MOBILE],
        ];

        foreach (['perm', 'temp', 'pickup'] as $p) {
            $rules["{$p}_province"] = ['nullable', \Illuminate\Validation\Rule::in(config('nepal.provinces'))];
            $rules["{$p}_district"] = 'nullable|string|max:60';
            $rules["{$p}_municipality"] = 'nullable|string|max:120';
            $rules["{$p}_ward"] = 'nullable|integer|between:1,35';
            $rules["{$p}_tole"] = 'nullable|string|max:120';
        }

        return Arr::only($rules, $this->profileFields());
    }

    /**
     * Visible required fields still empty, as "Section: Label" strings, so the app can say what's left.
     *
     * @return list<string>
     */
    public function missingFields(array $values): array
    {
        $missing = [];
        foreach ($this->sections() as $section) {
            foreach ($section['items'] as $item) {
                if (($item['kind'] ?? null) !== 'field' || ! ($item['required'] ?? false) || ! self::visible($item, $values)) {
                    continue;
                }
                $keys = $item['type'] === 'latlng' ? ["{$item['key']}_latitude", "{$item['key']}_longitude"] : [$item['key']];
                foreach ($keys as $key) {
                    if (blank($values[$key] ?? null)) {
                        $missing[] = "{$section['title']}: {$item['label']}";
                        break;
                    }
                }
            }
        }

        return $missing;
    }

    /** Required visible documents not yet uploaded. @return list<string> */
    public function missingDocuments(array $values): array
    {
        $missing = [];
        foreach ($this->documentItems($values) as $doc) {
            $uploaded = $doc['uploaded']['status'] ?? null;
            if ($doc['required'] && ! in_array($uploaded, [KycDocumentStatus::Pending->value, KycDocumentStatus::Approved->value], true)) {
                $missing[] = $doc['label'];
            }
        }

        return $missing;
    }

    public function document_number_rule(KycDocumentType $type): array
    {
        return match ($type) {
            KycDocumentType::NationalId => ['required', 'regex:'.KycFormSchemas::NIN_PATTERN],
            default => ['required', 'string', 'max:40'],
        };
    }

    public function findDocument(KycDocumentType $type): ?KycDocument
    {
        return $this->party->kycDocuments->firstWhere('type', $type);
    }

    public function party(): Model
    {
        return $this->party;
    }

    public function isVendor(): bool
    {
        return $this->party instanceof Vendor;
    }
}
