<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\TrashedUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\UserTrashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner decisions of 2026-11-06 (docs/delete-and-trash-plan.md T7b-2): a user with
 * any record cannot be moved to Trash (a warning says so); one with no records can,
 * except yourself and the last active Super Admin; a user in Trash cannot sign in;
 * the audit log keeps showing their name.
 */
class UserTrashTest extends TestCase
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

    private function staff(string $name = 'New Clerk'): User
    {
        $user = User::factory()->create(['name' => $name, 'role' => 'sales_staff', 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->admin->defaultCompany()->getKey()]);

        return $user;
    }

    public function test_a_user_with_no_records_goes_to_trash_cannot_sign_in_and_comes_back_on_restore(): void
    {
        $clerk = $this->staff();

        Livewire::actingAs($this->admin)
            ->test(EditUser::class, ['record' => $clerk->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Wrong'])
            ->assertHasActionErrors(['confirmation']);

        $this->assertNotSoftDeleted($clerk);

        Livewire::actingAs($this->admin)
            ->test(EditUser::class, ['record' => $clerk->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'New Clerk'])
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($clerk);
        $this->assertNull(User::query()->find($clerk->getKey()));

        // A user in Trash cannot sign in, and an open session of theirs finds no user.
        auth()->guard('web')->logout();
        $this->assertFalse(auth()->guard('web')->attempt(['email' => $clerk->email, 'password' => 'password']));
        $this->assertFalse(auth()->guard('web')->loginUsingId($clerk->getKey()));
        $this->assertGuest();

        Livewire::actingAs($this->admin)
            ->test(TrashedUsers::class)
            ->assertCanSeeTableRecords([$clerk])
            ->callTableAction('restore', $clerk)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($clerk);
        $this->assertSame('sales_staff', $clerk->fresh()->role);
    }

    public function test_a_user_with_a_record_cannot_go_to_trash_and_the_warning_names_it(): void
    {
        $clerk = $this->staff();
        DB::table('feed_posts')->insert([
            'company_id' => $this->admin->defaultCompany()->getKey(),
            'created_by' => $clerk->getKey(),
            'body' => 'Hello',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $why = app(UserTrashService::class)->refusal($clerk, $this->admin);
        $this->assertStringContainsString('Feed Posts (1)', (string) $why);

        Livewire::actingAs($this->admin)
            ->test(EditUser::class, ['record' => $clerk->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'New Clerk'])
            ->assertNotified(__('Not moved to trash'));

        $this->assertNotSoftDeleted($clerk);

        // The same from the list: the refused one stays, the free one goes.
        $free = $this->staff('Free Clerk');

        Livewire::actingAs($this->admin)
            ->test(ListUsers::class)
            ->callTableBulkAction('delete', [$clerk, $free], data: ['confirmation' => 'DELETE']);

        $this->assertNotSoftDeleted($clerk);
        $this->assertSoftDeleted($free);
    }

    public function test_nobody_moves_themselves_or_the_last_active_super_admin_to_trash(): void
    {
        $service = app(UserTrashService::class);

        $this->assertNotNull($service->refusal($this->admin, $this->admin));
        // The only active Super Admin, seen by someone else.
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $this->assertStringContainsString('last active Super Admin', (string) $service->refusal($this->admin, $manager));

        $second = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->assertNull($service->refusal($second, $this->admin));
        $this->assertNull($service->refusal($this->admin, $second));
    }

    public function test_the_audit_log_keeps_the_name_of_a_user_in_trash(): void
    {
        $clerk = $this->staff('Audit Clerk');
        $log = AuditLog::query()->create([
            'user_id' => $clerk->getKey(),
            'action' => 'updated',
            'auditable_type' => Voucher::class,
            'auditable_id' => 1,
        ]);

        $clerk->delete();

        $this->assertSame('Audit Clerk', $log->fresh()->actorLabel());
    }

    public function test_the_email_of_a_user_in_trash_stays_reserved(): void
    {
        $clerk = $this->staff();
        $clerk->delete();

        Livewire::actingAs($this->admin)
            ->test(CreateUser::class)
            ->fillForm(['name' => 'Someone', 'email' => $clerk->email, 'role' => 'sales_staff', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'is_active' => true])
            ->call('create')
            ->assertHasFormErrors(['email']);
    }

    public function test_only_a_user_manager_can_open_the_users_trash(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sales_staff', 'is_active' => true]));
        $this->assertFalse(UserResource::canDeleteAny());
        $this->assertFalse(TrashedUsers::canAccess());

        $this->actingAs($this->admin);
        $this->assertTrue(TrashedUsers::canAccess());
    }

    /** A new table or column that points at `users` must be sorted into "a record" or "not a record". */
    public function test_every_column_that_points_at_users_is_sorted_into_records_or_not_records(): void
    {
        $known = collect(UserTrashService::RECORD_COLUMNS)
            ->flatMap(fn (array $columns, string $table): array => array_map(fn (string $column): string => $table.'.'.$column, $columns))
            ->merge(UserTrashService::NOT_RECORDS)
            ->all();

        $found = [];

        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $foreignKey) {
                if ($foreignKey['foreign_table'] !== 'users') {
                    continue;
                }

                foreach ($foreignKey['columns'] as $column) {
                    $found[] = $table['name'].'.'.$column;
                }
            }
        }

        $this->assertSame([], array_values(array_diff($found, $known)), 'These columns point at users but are in neither RECORD_COLUMNS nor NOT_RECORDS of UserTrashService.');
        $this->assertSame([], array_values(array_diff($known, $found)), 'These entries of UserTrashService no longer point at users.');
    }
}
