<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CompanySettingsService;
use App\Services\LicenseActivationService;
use App\Services\ProductSetupService;
use App\Support\AdminPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InstallController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        abort_unless($this->tokenAccepted($request), 404);

        if ($this->hasAdminUser()) {
            return redirect('/admin/login');
        }

        return view('install');
    }

    public function store(
        Request $request,
        CompanySettingsService $company,
        ProductSetupService $setup,
        LicenseActivationService $licenses,
    ): RedirectResponse {
        abort_unless($this->tokenAccepted($request), 404);

        if ($this->hasAdminUser()) {
            return redirect('/admin/login');
        }

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:120'],
            'company_email' => ['nullable', 'email', 'max:120'],
            'company_phone' => ['nullable', 'string', 'max:60'],
            'currency' => ['required', 'string', 'max:12'],
            'timezone' => ['required', 'timezone'],
            'date_format' => ['required', 'string', 'max:30'],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:120', 'unique:users,email'],
            'admin_password' => ['required', 'string', 'confirmed', AdminPassword::rule()],
            'license_key' => ['nullable', 'string', 'max:32'],
            'demo_mode' => ['nullable', 'boolean'],
        ]);

        $company->save([
            'name' => $data['company_name'],
            'email' => $data['company_email'] ?? null,
            'phone' => $data['company_phone'] ?? null,
            'currency' => $data['currency'],
            'timezone' => $data['timezone'],
            'date_format' => $data['date_format'],
        ]);

        User::query()->create([
            'name' => $data['admin_name'],
            'email' => $data['admin_email'],
            'password' => $data['admin_password'],
            'role' => 'super_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        if (filled($data['license_key'] ?? null)) {
            $licenses->activate([
                'key' => $data['license_key'],
                'licensed_to' => $data['company_name'],
                'support_email' => $data['company_email'] ?? $data['admin_email'],
            ]);
        }

        $setup->save([
            'installed' => true,
            'onboarding_completed' => true,
            'demo_mode' => (bool) ($data['demo_mode'] ?? false),
            'demo_notice' => 'Demo mode is enabled. Sample data is safe to explore.',
        ]);

        return redirect('/admin/login')->with('status', 'Installation completed. Sign in with your admin account.');
    }

    protected function hasAdminUser(): bool
    {
        return User::query()->where('role', 'super_admin')->exists();
    }

    /**
     * When INSTALL_TOKEN is set, /install is only reachable as /install?token=...
     * (audit SEC-13). Unset keeps the old open behaviour for local installs.
     */
    protected function tokenAccepted(Request $request): bool
    {
        $expected = (string) config('app.install_token');

        return $expected === ''
            || hash_equals($expected, (string) ($request->input('install_token') ?? $request->query('token')));
    }
}
