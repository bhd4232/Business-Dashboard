<?php

namespace Tests\Feature;

use App\Filament\Auth\AdminLogin;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Audit SEC-13: staff may protect their account with an authenticator app.
 * It is optional; once switched on, the password alone signs nobody in, on
 * any staff panel.
 */
class StaffTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public static function staffPanels(): array
    {
        return [['admin'], ['office'], ['trade']];
    }

    #[DataProvider('staffPanels')]
    public function test_a_user_with_an_authenticator_app_is_not_signed_in_by_the_password_alone(string $panel): void
    {
        // Who may enter the office / trade panels is not the subject here.
        $this->partialMock(\App\Services\ImsOfficeCompanies::class)->shouldReceive('mayEnter')->andReturnTrue();
        $this->partialMock(\App\Services\TradePortalCompanies::class)->shouldReceive('mayEnter')->andReturnTrue();
        Filament::setCurrentPanel(Filament::getPanel($panel));
        $provider = AppAuthentication::make();
        $staff = User::factory()->create(['email' => 'boss@example.test', 'password' => Hash::make('right-password'), 'role' => 'super_admin']);
        $staff->saveAppAuthenticationSecret($provider->generateSecret());

        $page = Livewire::test(AdminLogin::class)
            ->fillForm(['email' => 'boss@example.test', 'password' => 'right-password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertGuest();

        $page->set('data.multiFactor.app.code', '000000')->call('authenticate');
        $this->assertGuest();

        $page->set('data.multiFactor.app.code', $provider->getCurrentCode($staff))->call('authenticate');
        $this->assertAuthenticatedAs($staff);
    }

    public function test_a_user_without_an_authenticator_app_signs_in_as_before(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $staff = User::factory()->create(['email' => 'boss@example.test', 'password' => Hash::make('right-password'), 'role' => 'super_admin']);

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => 'boss@example.test', 'password' => 'right-password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($staff);
    }

    public function test_the_secret_is_stored_encrypted_and_kept_out_of_the_audit_log(): void
    {
        $staff = User::factory()->create(['role' => 'super_admin']);
        $staff->saveAppAuthenticationSecret('PLAINSECRET234567');

        $this->assertNotSame('PLAINSECRET234567', $staff->getRawOriginal('app_authentication_secret'));
        $this->assertStringNotContainsString('PLAINSECRET234567', (string) json_encode(\App\Models\AuditLog::query()->withoutGlobalScopes()->get()->toArray()));
        $this->assertArrayNotHasKey('app_authentication_secret', $staff->toArray());
    }

    public function test_only_a_super_admin_can_switch_off_someone_elses_authenticator_app(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $boss = User::factory()->create(['role' => 'super_admin']);
        \App\Models\UserRole::query()->updateOrCreate(['slug' => 'user_manager'], [
            'name' => 'User Manager', 'permissions' => ['dashboard.view', 'users.manage'], 'is_active' => true,
        ]);
        $manager = User::factory()->create(['role' => 'user_manager', 'is_active' => true]);
        $staff = User::factory()->create(['role' => 'user_manager', 'is_active' => true]);
        $staff->saveAppAuthenticationSecret('PLAINSECRET234567');

        $this->actingAs($manager);
        Livewire::test(\App\Filament\Resources\Users\Pages\EditUser::class, ['record' => $staff->getKey()])
            ->assertActionHidden('resetTwoFactor');

        $this->actingAs($boss);
        Livewire::test(\App\Filament\Resources\Users\Pages\EditUser::class, ['record' => $staff->getKey()])
            ->callAction('resetTwoFactor');

        $this->assertNull($staff->refresh()->getAppAuthenticationSecret());
        $this->assertDatabaseHas('audit_logs', ['action' => 'two_factor_reset']);
    }

    #[DataProvider('staffPanels')]
    public function test_the_owner_can_make_the_authenticator_app_required_on_every_staff_panel(string $panel): void
    {
        $filament = Filament::getPanel($panel);

        $this->assertFalse($filament->isMultiFactorAuthenticationRequired(), 'optional by default');

        config(['security.staff_two_factor_required' => true]);
        $this->assertTrue($filament->isMultiFactorAuthenticationRequired());
    }
}
