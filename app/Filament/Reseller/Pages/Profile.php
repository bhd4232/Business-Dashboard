<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Services\ResellerProfileService;
use BackedEnum;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rules\Password;

/**
 * Reseller portal Phase 5 (13_RESELLER_PORTAL_PLAN.md §3 row 7): name, business
 * name, email, SMS choice and password change. The phone number is read-only -- it is the login, and
 * every record (orders, commissions, payouts) is tied to it. Same rules as the
 * storefront's own profile page: a new password needs the current one, and an
 * email already used by another login account is refused.
 */
class Profile extends Page
{
    use ForApprovedResellers;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?int $navigationSort = 12;

    protected string $view = 'filament.reseller.pages.profile';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function getTitle(): string
    {
        return __('Profile');
    }

    public static function getNavigationLabel(): string
    {
        return __('Profile');
    }

    public function mount(): void
    {
        $reseller = $this->reseller();

        $this->form->fill(app(ResellerProfileService::class)->show($reseller));
    }

    public function form(Schema $schema): Schema
    {
        $reseller = $this->reseller();

        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Personal details'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(255),

                        TextInput::make('business_name')
                            ->label(__('Business name'))
                            ->maxLength(255),

                        TextInput::make('phone')
                            ->label(__('Phone'))
                            ->disabled()
                            ->dehydrated(false)
                            ->infoTip(__('You log in with this number, so it cannot be changed here.')),

                        TextInput::make('email')
                            ->label(__('Email'))
                            ->maxLength(255)
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($reseller): void {
                                if ($problem = app(ResellerProfileService::class)->emailProblem($reseller, filled($value) ? trim((string) $value) : null)) {
                                    $fail($problem);
                                }
                            }),
                    ]),

                Section::make(__('Messages'))
                    ->schema([
                        Toggle::make('sms')
                            ->label(__('Send me SMS about my orders and money'))
                            ->infoTip(__('The bell here always shows these messages. Login codes are still sent by SMS.')),
                    ]),

                Section::make(__('Change password'))
                    ->infoTip(__('Leave these empty to keep your current password.'))
                    ->schema([
                        TextInput::make('current_password')
                            ->label(__('Current password'))
                            ->password()
                            ->revealable()
                            ->autocomplete('current-password')
                            ->required(fn (Get $get): bool => filled($get('password')))
                            ->dehydrated(false),

                        TextInput::make('password')
                            ->label(__('New password'))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->rule(Password::default())
                            ->same('passwordConfirmation')
                            ->validationAttribute(__('password')),

                        TextInput::make('passwordConfirmation')
                            ->label(__('Confirm new password'))
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->required(fn (Get $get): bool => filled($get('password')))
                            ->dehydrated(false),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $reseller = $this->reseller();
        $profiles = app(ResellerProfileService::class);
        $changingPassword = filled($data['password'] ?? null);

        // The current password is checked first, so a wrong one changes nothing.
        if ($changingPassword) {
            $profiles->changePassword($reseller, (string) ($this->data['current_password'] ?? ''), $data['password'], field: 'data.current_password');

            // The panel's AuthenticateSession middleware signs a session out
            // when the stored password hash stops matching -- without this the
            // reseller would be logged out by their own password change
            // (same step Filament's own EditProfile page takes).
            session()->put('password_hash_'.Filament::getAuthGuard(), $reseller->getAuthPassword());
        }

        $profiles->update($reseller, $data, 'data.email');

        $this->data['current_password'] = null;
        $this->data['password'] = null;
        $this->data['passwordConfirmation'] = null;

        Notification::make()
            ->title(__('Your profile has been updated.'))
            ->success()
            ->send();
    }
}
