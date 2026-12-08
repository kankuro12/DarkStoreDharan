<?php

namespace Tests\Feature\Api;

use App\Enums\KycDocumentType;
use App\Enums\VerificationStatus;
use App\Models\City;
use App\Models\DeliveryAgent;
use App\Models\Vendor;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

/** In-app account self-service for vendors and riders: verification, documents, password, location. */
class PartnerAccountApiTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $city;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->city = $this->makeCity();
        $this->warehouse = $this->makeWarehouse($this->city);
        $this->warehouse->cities()->syncWithoutDetaching([$this->city->id]);
    }

    private function auth(string $kind, $party): array
    {
        $this->app['auth']->forgetGuards(); // the test app would otherwise keep the previous account signed in

        return ['Authorization' => 'Bearer '.$party->createToken('test', [$kind])->plainTextToken];
    }

    private function img(): UploadedFile
    {
        return UploadedFile::fake()->image('doc.jpg', 400, 300);
    }

    private function riderProfile(): array
    {
        return [
            'name' => 'Hari Tamang', 'date_of_birth' => '1995-04-01', 'gender' => 'male',
            'perm_province' => 'Koshi Province', 'perm_district' => 'Sunsari', 'perm_municipality' => 'Dharan', 'perm_ward' => 8,
            'emergency_contact_name' => 'Sita', 'emergency_contact_relation' => 'Sister', 'emergency_contact_phone' => '9841000000',
            'home_warehouse_id' => $this->warehouse->id, 'base_latitude' => 26.81, 'base_longitude' => 87.28,
            'payout_method' => 'wallet', 'wallet_id' => '9841000001',
        ];
    }

    public function test_rider_completes_verification_in_the_app(): void
    {
        $rider = $this->makeRider(['city_id' => $this->city->id, 'vehicle_type' => 'bicycle']);
        $auth = $this->auth('rider', $rider);

        $start = $this->getJson('/api/rider/verification', $auth)->assertOk()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('profile_editable', true);
        $this->assertContains('Profile Photo (Selfie)', $start->json('missing_documents'));
        $this->assertNotContains('Vehicle', array_column($start->json('sections'), 'title')); // bicycle: no vehicle papers

        // Too young is refused.
        $this->putJson('/api/rider/verification/profile', ['date_of_birth' => now()->subYears(16)->toDateString()], $auth)
            ->assertStatus(422)->assertJsonValidationErrors('date_of_birth');

        $this->putJson('/api/rider/verification/profile', $this->riderProfile(), $auth)->assertOk()
            ->assertJsonPath('missing_fields', []);

        // Submitting before documents lists what's missing.
        $this->postJson('/api/rider/verification/submit', ['agreement' => true], $auth)->assertStatus(422)->assertJsonStructure(['missing']);

        $this->post('/api/rider/verification/documents/profile_photo', ['file_front' => $this->img()], $auth)->assertOk();
        $this->post('/api/rider/verification/documents/citizenship', [
            'file_front' => $this->img(), 'file_back' => $this->img(), 'document_number' => '12-34-5678', 'issuing_authority' => 'Sunsari',
        ], $auth)->assertOk()->assertJsonPath('missing_documents', []);

        $this->getJson('/api/rider/verification/documents/citizenship/back', $auth)->assertOk();

        $this->postJson('/api/rider/verification/submit', ['agreement' => false], $auth)->assertStatus(422);
        $this->postJson('/api/rider/verification/submit', ['agreement' => true], $auth)->assertOk()->assertJsonPath('status', 'submitted');

        $rider->refresh();
        $this->assertSame(VerificationStatus::Submitted, $rider->verification_status);
        $this->assertNotNull($rider->agreement_accepted_at);

        // Locked while under review.
        $this->putJson('/api/rider/verification/profile', ['name' => 'Changed'], $auth)->assertForbidden();
        $this->post('/api/rider/verification/documents/profile_photo', ['file_front' => $this->img()], $auth)->assertForbidden();
    }

    public function test_motorized_rider_needs_vehicle_papers_with_valid_expiry(): void
    {
        $rider = $this->makeRider(['city_id' => $this->city->id, 'vehicle_type' => 'scooter']);
        $auth = $this->auth('rider', $rider);

        $sections = $this->getJson('/api/rider/verification', $auth)->json('sections');
        $this->assertContains('Vehicle', array_column($sections, 'title'));

        $this->post('/api/rider/verification/documents/driving_license', [
            'file_front' => $this->img(), 'file_back' => $this->img(), 'document_number' => '01-02-123', 'license_category' => 'B',
            'expires_on' => now()->subDay()->toDateString(),
        ], $auth)->assertStatus(422)->assertJsonValidationErrors(['license_category', 'expires_on']);

        $this->post('/api/rider/verification/documents/driving_license', [
            'file_front' => $this->img(), 'file_back' => $this->img(), 'document_number' => '01-02-123', 'license_category' => 'K',
            'expires_on' => now()->addYear()->toDateString(),
        ], $auth)->assertOk();

        $this->assertSame(['license_category' => 'K'], $rider->kycDocuments()->where('type', KycDocumentType::DrivingLicense)->first()->meta);
    }

    public function test_vendor_pan_is_copied_onto_the_pan_certificate(): void
    {
        $vendor = $this->makeVendor(['city_id' => $this->city->id, 'pan_number' => '612345678']);
        $auth = $this->auth('vendor', $vendor);

        $this->post('/api/vendor/verification/documents/pan_certificate', ['file_front' => $this->img()], $auth)->assertOk();

        $doc = $vendor->kycDocuments()->where('type', KycDocumentType::PanCertificate)->first();
        $this->assertSame('612345678', $doc->document_number);

        $other = $this->makeVendor(['city_id' => $this->city->id]);
        $authOther = $this->auth('vendor', $other);
        $this->putJson('/api/vendor/verification/profile', ['pan_number' => '612345678'], $authOther)
            ->assertStatus(422)->assertJsonValidationErrors('pan_number');
    }

    public function test_cannot_read_another_accounts_document(): void
    {
        $a = $this->makeVendor(['city_id' => $this->city->id]);
        $b = $this->makeVendor(['city_id' => $this->city->id]);
        $this->post('/api/vendor/verification/documents/pan_certificate', ['file_front' => $this->img()], $this->auth('vendor', $a))->assertOk();

        $authB = $this->auth('vendor', $b);
        $this->getJson('/api/vendor/verification/documents/pan_certificate/front', $authB)->assertNotFound();
    }

    public function test_password_reset_by_texted_code(): void
    {
        $rider = $this->makeRider(['city_id' => $this->city->id, 'phone' => '9812111222']);
        $rider->createToken('old-phone', ['rider']);

        $this->postJson('/api/rider/password/code', ['phone' => '9800000099'])->assertOk(); // unknown number: same answer
        $this->postJson('/api/rider/password/code', ['phone' => '9812111222'])->assertOk();

        // Read the issued code by replacing it with a known one (codes are hashed).
        \App\Models\OtpCode::where('phone', '9812111222')->update(['code' => Hash::make('654321')]);

        $this->postJson('/api/rider/password/reset', ['phone' => '9812111222', 'otp_code' => '111111', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
            ->assertStatus(422);
        $this->postJson('/api/rider/password/reset', ['phone' => '9812111222', 'otp_code' => '654321', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
            ->assertOk();

        $this->assertTrue(Hash::check('New-pass-123', $rider->fresh()->password));
        $this->assertSame(0, $rider->tokens()->count());
    }

    public function test_approved_vendor_requests_a_pickup_location_change(): void
    {
        $vendor = $this->makeVendor(['city_id' => $this->city->id, 'verification_status' => VerificationStatus::Approved]);
        $auth = $this->auth('vendor', $vendor);
        $payload = [
            'city_id' => $this->city->id, 'pickup_province' => 'Koshi Province', 'pickup_district' => 'Sunsari',
            'pickup_municipality' => 'Itahari', 'pickup_ward' => 4, 'pickup_latitude' => 26.66, 'pickup_longitude' => 87.27,
            'reason' => 'Moved to a bigger store',
        ];

        $this->getJson('/api/vendor/location', $auth)->assertOk()->assertJsonPath('can_request', true);
        $this->postJson('/api/vendor/location', $payload, $auth)->assertOk();
        $this->postJson('/api/vendor/location', $payload, $auth)->assertStatus(422); // one pending at a time
        $this->getJson('/api/vendor/location', $auth)->assertJsonPath('can_request', false)->assertJsonPath('requests.0.status', 'pending');
    }

    public function test_change_password_needs_the_current_one(): void
    {
        $vendor = $this->makeVendor(['city_id' => $this->city->id]);
        $auth = $this->auth('vendor', $vendor);

        $this->postJson('/api/vendor/password/change', ['current_password' => 'wrong', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'], $auth)
            ->assertStatus(422);
        $this->postJson('/api/vendor/password/change', ['current_password' => 'vendor-secret', 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'], $auth)
            ->assertOk();
        $this->assertTrue(Hash::check('New-pass-123', $vendor->fresh()->password));
    }
}
