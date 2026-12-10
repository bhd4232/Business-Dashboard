<?php

namespace Tests\Feature;

use App\Filament\Auth\AdminLogin;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** The optional username also signs in on the web admin (owner request 2026-12-09). */
class WebUsernameLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_a_username_signs_in_to_the_admin_like_the_email(): void
    {
        $staff = User::factory()->create(['email' => 'boss@example.test', 'username' => 'the.boss', 'password' => Hash::make('right-password'), 'role' => 'super_admin']);

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => 'The.Boss', 'password' => 'right-password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($staff);
    }

    public function test_a_wrong_username_fails_like_a_wrong_password(): void
    {
        User::factory()->create(['email' => 'boss@example.test', 'username' => 'the.boss', 'password' => Hash::make('right-password'), 'role' => 'super_admin']);

        Livewire::test(AdminLogin::class)
            ->fillForm(['email' => 'nobody.here', 'password' => 'right-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }
}
