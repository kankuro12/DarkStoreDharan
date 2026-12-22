<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\DeliveryAgents\Pages\ManageDeliveryAgents;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\DeliveryAgent;
use App\Models\User;
use App\Models\Warehouse;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $dharan;

    private City $biratnagar;

    private Warehouse $dharanWarehouse;

    private Warehouse $biratnagarWarehouse;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->dharan = $this->makeCity('Dharan');
        $this->biratnagar = $this->makeCity('Biratnagar');
        $this->dharanWarehouse = $this->makeWarehouse($this->dharan, 'WH-DHN-01');
        $this->biratnagarWarehouse = $this->makeWarehouse($this->biratnagar, 'WH-BRT-01');
        $this->superAdmin = User::factory()->superAdmin()->create();
    }

    public function test_super_admin_can_create_multiple_city_admins_for_same_city(): void
    {
        Livewire::actingAs($this->superAdmin)
            ->test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Dharan Admin One',
                'email' => 'admin1@dharan.test',
                'phone' => '9800001001',
                'password' => 'strong-pass-1',
                'role' => UserRole::Admin->value,
                'city_id' => $this->dharan->id,
                'is_active' => true,
            ])
            ->assertHasNoActionErrors()
            ->callAction('create', data: [
                'name' => 'Dharan Admin Two',
                'email' => 'admin2@dharan.test',
                'phone' => '9800001002',
                'password' => 'strong-pass-2',
                'role' => UserRole::Admin->value,
                'city_id' => $this->dharan->id,
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(2, $this->dharan->admins()->count());

        $adminOne = User::where('email', 'admin1@dharan.test')->firstOrFail();
        $this->assertSame(UserRole::Admin, $adminOne->role);
        $this->assertSame($this->dharan->id, $adminOne->city_id);
        $this->assertTrue($adminOne->is_active);
        $this->assertTrue(Hash::check('strong-pass-1', $adminOne->password));

        $audit = AuditLog::where('action', 'staff_created')
            ->where('subject_id', $adminOne->id)
            ->firstOrFail();

        $this->assertArrayNotHasKey('password', $audit->after ?? []);
        $this->assertSame(UserRole::Admin->value, $audit->after['role']);
        $this->assertSame($this->dharan->id, $audit->after['city_id']);
    }

    public function test_super_admin_cannot_create_city_admin_without_city(): void
    {
        Livewire::actingAs($this->superAdmin)
            ->test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Unbound Admin',
                'email' => 'unbound@dharan.test',
                'password' => 'strong-pass-1',
                'role' => UserRole::Admin->value,
                'city_id' => null,
                'is_active' => true,
            ])
            ->assertHasActionErrors(['city_id']);

        $this->assertDatabaseMissing('users', ['email' => 'unbound@dharan.test']);
    }

    public function test_super_admin_accounts_are_read_only_in_web_ui(): void
    {
        $otherSuperAdmin = User::factory()->superAdmin()->create([
            'name' => 'Other Super Admin',
            'email' => 'other-super@test.np',
        ]);

        Livewire::actingAs($this->superAdmin)
            ->test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Web Super Admin',
                'email' => 'web-super@test.np',
                'password' => 'strong-pass-1',
                'role' => UserRole::SuperAdmin->value,
                'is_active' => true,
            ])
            ->assertHasActionErrors(['role']);

        Livewire::actingAs($this->superAdmin)
            ->test(ManageUsers::class)
            ->assertCanSeeTableRecords([$otherSuperAdmin])
            ->assertTableActionHidden('edit', $otherSuperAdmin)
            ->assertTableActionHidden('toggleActive', $otherSuperAdmin)
            ->assertTableActionHidden('delete', $otherSuperAdmin);

        $this->assertDatabaseMissing('users', ['email' => 'web-super@test.np']);

        $this->actingAs($this->superAdmin);
        $this->assertFalse(UserResource::canEdit($otherSuperAdmin));
        $this->assertFalse(UserResource::canDelete($otherSuperAdmin));
        $this->assertFalse(UserResource::canEdit($this->superAdmin));
        $this->assertFalse(UserResource::canDelete($this->superAdmin));
    }

    public function test_super_admin_can_edit_suspend_reactivate_and_delete_city_admin(): void
    {
        $cityAdmin = User::factory()->cityAdmin($this->dharan)->create([
            'name' => 'Old Name',
            'email' => 'manage-me@dharan.test',
        ]);

        Livewire::actingAs($this->superAdmin)
            ->test(ManageUsers::class)
            ->callTableAction('edit', $cityAdmin, data: [
                'name' => 'Updated Name',
                'email' => 'manage-me@dharan.test',
                'role' => UserRole::Admin->value,
                'city_id' => $this->dharan->id,
                'is_active' => true,
            ])
            ->assertHasNoTableActionErrors()
            ->callTableAction('toggleActive', $cityAdmin);

        $cityAdmin->refresh();
        $this->assertSame('Updated Name', $cityAdmin->name);
        $this->assertFalse($cityAdmin->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_updated', 'subject_id' => $cityAdmin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_deactivated', 'subject_id' => $cityAdmin->id]);

        // Suspended city admin is immediately blocked from /admin.
        $this->actingAs($cityAdmin)->get('/admin')->assertForbidden();

        // Reactivate.
        Livewire::actingAs($this->superAdmin)
            ->test(ManageUsers::class)
            ->callTableAction('toggleActive', $cityAdmin);

        $this->assertTrue($cityAdmin->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_activated', 'subject_id' => $cityAdmin->id]);

        // Delete.
        Livewire::actingAs($this->superAdmin)
            ->test(ManageUsers::class)
            ->callTableAction('delete', $cityAdmin);

        $this->assertDatabaseMissing('users', ['id' => $cityAdmin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_deleted', 'subject_id' => $cityAdmin->id]);
    }

    public function test_unbound_admin_without_city_cannot_access_panel(): void
    {
        $unboundAdmin = User::factory()->create([
            'role' => UserRole::Admin,
            'city_id' => null,
            'is_active' => true,
        ]);

        $this->actingAs($unboundAdmin)->get('/admin')->assertForbidden();
    }

    public function test_city_admin_manages_lower_staff_in_own_city_only(): void
    {
        $cityAdmin = User::factory()->cityAdmin($this->dharan)->create();
        $otherCityAdmin = User::factory()->cityAdmin($this->biratnagar)->create();
        $dharanStaff = User::factory()->create([
            'role' => UserRole::WarehouseManager,
            'city_id' => $this->dharan->id,
            'warehouse_id' => $this->dharanWarehouse->id,
        ]);
        $biratnagarStaff = User::factory()->create([
            'role' => UserRole::WarehouseManager,
            'city_id' => $this->biratnagar->id,
            'warehouse_id' => $this->biratnagarWarehouse->id,
        ]);

        Livewire::actingAs($cityAdmin)
            ->test(ManageUsers::class)
            ->assertCanSeeTableRecords([$dharanStaff])
            ->assertCanNotSeeTableRecords([$cityAdmin, $otherCityAdmin, $this->superAdmin, $biratnagarStaff])
            ->callAction('create', data: [
                'name' => 'Dharan Coordinator',
                'email' => 'coord@dharan.test',
                'password' => 'strong-pass-1',
                'role' => UserRole::DeliveryCoordinator->value,
                'warehouse_id' => $this->dharanWarehouse->id,
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $coordinator = User::where('email', 'coord@dharan.test')->firstOrFail();
        $this->assertSame($this->dharan->id, $coordinator->city_id);

        // City admin cannot assign another city's warehouse.
        Livewire::actingAs($cityAdmin)
            ->test(ManageUsers::class)
            ->callAction('create', data: [
                'name' => 'Cross City Manager',
                'email' => 'cross@dharan.test',
                'password' => 'strong-pass-1',
                'role' => UserRole::WarehouseManager->value,
                'warehouse_id' => $this->biratnagarWarehouse->id,
                'is_active' => true,
            ])
            ->assertHasActionErrors(['warehouse_id']);

        $this->assertDatabaseMissing('users', ['email' => 'cross@dharan.test']);

        // City admin cannot create Admin or SuperAdmin even via forged payload.
        $this->actingAs($cityAdmin);

        foreach ([UserRole::Admin->value, UserRole::SuperAdmin->value] as $forbiddenRole) {
            try {
                UserResource::sanitizeStaffData([
                    'name' => 'Escalated',
                    'email' => "escalated-{$forbiddenRole}@dharan.test",
                    'role' => $forbiddenRole,
                    'city_id' => $this->dharan->id,
                ]);
                $this->fail("City Admin should not be allowed to assign role {$forbiddenRole}");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_lower_staff_cannot_access_user_management(): void
    {
        foreach ([UserRole::WarehouseManager, UserRole::Finance, UserRole::DeliveryCoordinator, UserRole::PickerPacker] as $role) {
            $staff = User::factory()->create([
                'role' => $role,
                'warehouse_id' => $this->dharanWarehouse->id,
            ]);

            $this->actingAs($staff)->get('/admin/users')->assertForbidden();
        }
    }

    public function test_delivery_coordinator_created_by_city_admin_is_confined_to_that_city(): void
    {
        $dharanRider = DeliveryAgent::create([
            'name' => 'Dharan Rider',
            'phone' => '9800002001',
            'email' => 'drider@test.np',
            'password' => 'secret-pass-123',
            'city_id' => $this->dharan->id,
            'home_warehouse_id' => $this->dharanWarehouse->id,
        ]);
        $biratnagarRider = DeliveryAgent::create([
            'name' => 'Biratnagar Rider',
            'phone' => '9800002002',
            'email' => 'brider@test.np',
            'password' => 'secret-pass-123',
            'city_id' => $this->biratnagar->id,
            'home_warehouse_id' => $this->biratnagarWarehouse->id,
        ]);

        $coordinator = User::factory()->create([
            'role' => UserRole::DeliveryCoordinator,
            'city_id' => $this->dharan->id,
        ]);

        Livewire::actingAs($coordinator)
            ->test(ManageDeliveryAgents::class)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$dharanRider])
            ->assertCanNotSeeTableRecords([$biratnagarRider]);
    }
}
