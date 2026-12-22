<?php

namespace Tests\Feature\Vendor;

use App\Enums\UserRole;
use App\Filament\Pages\VendorSettings;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\User;
use App\Services\Vendor\VendorFeatureService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

class VendorFeatureToggleTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->city = $this->makeCity();
    }

    public function test_vendor_feature_is_enabled_by_default(): void
    {
        $this->assertTrue(app(VendorFeatureService::class)->isEnabled());
        $this->get('/vendor/login')->assertOk();
        $this->get('/vendor/register')->assertOk();
        $this->getJson('/api/vendor/signup/options')->assertOk();
    }

    public function test_only_super_admin_can_access_vendor_settings_page(): void
    {
        $cityAdmin = User::factory()->create(['role' => UserRole::Admin, 'city_id' => $this->city->id]);
        $catalogManager = User::factory()->create(['role' => UserRole::CatalogManager]);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $this->actingAs($cityAdmin)->get('/admin/vendor-settings')->assertForbidden();
        $this->actingAs($catalogManager)->get('/admin/vendor-settings')->assertForbidden();
        $this->actingAs($finance)->get('/admin/vendor-settings')->assertForbidden();

        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $this->actingAs($superAdmin)
            ->get('/admin/vendor-settings')
            ->assertOk()
            ->assertSee('Enable vendor portal & supplier features');
    }

    public function test_super_admin_can_disable_and_reenable_vendor_feature_from_settings_page(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($superAdmin)
            ->test(VendorSettings::class)
            ->assertFormSet(['enabled' => true])
            ->fillForm(['enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse(app(VendorFeatureService::class)->isEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'vendor_feature_updated']);

        // Portal and API are blocked (404), while rider routes remain unaffected
        $this->get('/vendor/login')->assertNotFound();
        $this->get('/vendor/register')->assertNotFound();
        $this->getJson('/api/vendor/signup/options')->assertNotFound();
        $this->postJson('/api/vendor/login', ['login' => '9800000000', 'password' => 'secret'])->assertNotFound();
        $this->postJson('/api/vendor/password/code', ['phone' => '9800000000'])->assertNotFound();
        $this->getJson('/api/rider/signup/options')->assertOk();

        // Admin vendor & payout screens are hidden/blocked, but Vendor Settings stays accessible
        $this->actingAs($superAdmin)->get('/admin/vendors')->assertForbidden();
        $this->actingAs($superAdmin)->get('/admin/vendor-payouts')->assertForbidden();
        $this->actingAs($superAdmin)->get('/admin/vendor-settings')->assertOk();

        // Storefront hides vendor links and supplier help section while keeping rider links
        $this->get(route('storefront.contact'))
            ->assertOk()
            ->assertSee(url('/rider/register'), false)
            ->assertDontSee(url('/vendor/register'), false)
            ->assertDontSee(url('/vendor/login'), false);

        $this->get(route('storefront.help'))
            ->assertOk()
            ->assertSee('How to become a delivery rider')
            ->assertDontSee('How to supply products to us')
            ->assertDontSee(url('/vendor/register'), false);

        // Re-enable from Vendor Settings
        Livewire::actingAs($superAdmin)
            ->test(VendorSettings::class)
            ->assertFormSet(['enabled' => false])
            ->fillForm(['enabled' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(app(VendorFeatureService::class)->isEnabled());
        $this->assertSame(2, AuditLog::where('action', 'vendor_feature_updated')->count());

        $this->get('/vendor/login')->assertOk();
        $this->getJson('/api/vendor/signup/options')->assertOk();
        $this->actingAs($superAdmin)->get('/admin/vendors')->assertOk();
        $this->actingAs($superAdmin)->get('/admin/vendor-payouts')->assertOk();
    }
}
