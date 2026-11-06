<?php

namespace Tests\Feature;

use App\Filament\Resources\UserRoles\Pages\CreateUserRole;
use App\Filament\Resources\UserRoles\Pages\EditUserRole;
use App\Filament\Resources\UserRoles\Pages\TrashedUserRoles;
use App\Filament\Resources\UserRoles\UserRoleResource;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner request 2026-11-01, phase T7b of docs/delete-and-trash-plan.md: a custom
 * user role goes to Trash when deleted. Its users have no permissions from it
 * while it is in Trash (the safe side) and get them back on Restore.
 */
class UserRoleTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($company);
        $this->session(['current_company_id' => $company->getKey()]);
    }

    private function role(): UserRole
    {
        return UserRole::query()->create([
            'name' => 'Packer',
            'slug' => 'packer',
            'permissions' => ['dashboard.view'],
            'is_active' => true,
        ]);
    }

    public function test_a_role_goes_to_trash_after_its_name_is_typed_and_its_users_lose_its_permissions_until_restore(): void
    {
        $role = $this->role();
        $packer = User::factory()->create(['role' => 'packer', 'is_active' => true]);
        $this->assertTrue($packer->hasPermission('dashboard.view'));

        Livewire::actingAs($this->admin)
            ->test(EditUserRole::class, ['record' => $role->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Wrong'])
            ->assertHasActionErrors(['confirmation']);

        $this->assertNotSoftDeleted($role);

        Livewire::actingAs($this->admin)
            ->test(EditUserRole::class, ['record' => $role->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Packer'])
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($role);
        $this->assertArrayNotHasKey('packer', User::roleOptions());
        $this->assertFalse($packer->fresh()->hasPermission('dashboard.view'));

        Livewire::actingAs($this->admin)
            ->test(TrashedUserRoles::class)
            ->assertCanSeeTableRecords([$role])
            ->callTableAction('restore', $role)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($role);
        $this->assertArrayHasKey('packer', User::roleOptions());
        $this->assertTrue($packer->fresh()->hasPermission('dashboard.view'));
    }

    public function test_a_role_in_trash_keeps_its_slug_and_is_deleted_permanently_only_by_name(): void
    {
        $role = $this->role();
        $role->delete();

        Livewire::actingAs($this->admin)
            ->test(CreateUserRole::class)
            ->fillForm(['name' => 'Packer again', 'slug' => 'packer', 'is_active' => true, 'permissions' => ['dashboard.view']])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        Livewire::actingAs($this->admin)
            ->test(TrashedUserRoles::class)
            ->callTableAction('forceDelete', $role, data: ['confirmation' => 'wrong'])
            ->assertHasTableActionErrors(['confirmation']);

        $this->assertSoftDeleted($role);

        Livewire::actingAs($this->admin)
            ->test(TrashedUserRoles::class)
            ->callTableAction('forceDelete', $role, data: ['confirmation' => 'Packer'])
            ->assertHasNoTableActionErrors();

        $this->assertModelMissing($role);
    }

    public function test_only_a_super_admin_can_open_the_roles_trash(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $this->actingAs($manager);

        $this->assertFalse(UserRoleResource::canDeleteAny());
        $this->assertFalse(UserRoleResource::canRestoreAny());
        $this->assertFalse(UserRoleResource::canForceDeleteAny());
        $this->assertFalse(TrashedUserRoles::canAccess());

        $this->actingAs($this->admin);
        $this->assertTrue(TrashedUserRoles::canAccess());
    }
}
