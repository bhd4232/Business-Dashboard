<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\Customer;
use App\Models\ResellerStaff;
use App\Services\CustomerAccountService;
use App\Support\InfoTip;
use App\Support\StorefrontApi\Phone;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Phase 3: the reseller's own team (staff logins). Owner only -- the
 * ForApprovedResellers default keeps staff themselves out of this page.
 * A staff member signs in with their own phone/email and password and
 * may only handle this reseller's orders, customers and incomplete
 * orders; money, settings, coupons, expenses and this page stay with
 * the owner. Deactivating a staff login ends it at once.
 */
class Team extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 21;

    protected string $view = 'filament.reseller.pages.team';

    public static function getNavigationLabel(): string
    {
        return __('My team');
    }

    public function getTitle(): string
    {
        return __('My team');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('My team'),
            __('Staff sign in with their own phone or email and can only handle your orders and customers. Money and settings stay with you.'),
        );
    }

    public function table(Table $table): Table
    {
        $resellerId = (int) $this->reseller()->getKey();

        return $table
            ->stackedOnMobile()
            ->query(fn (): Builder => ResellerStaff::query()
                ->with('staff')
                ->where('reseller_customer_id', $resellerId))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('staff.name')
                    ->label(__('Name'))
                    ->searchable(),
                TextColumn::make('staff.phone')
                    ->label(__('Phone'))
                    ->placeholder('—'),
                TextColumn::make('staff.email')
                    ->label(__('Email'))
                    ->placeholder('—'),
                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->state(fn (ResellerStaff $record): string => $record->is_active ? __('Active') : __('Off')),
            ])
            ->headerActions([
                Action::make('addStaff')
                    ->label(__('Add staff'))
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalSubmitActionLabel(__('Add'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->maxLength(120)
                            ->required(),
                        TextInput::make('phone')
                            ->label(__('Phone'))
                            ->placeholder('01XXXXXXXXX')
                            ->maxLength(30)
                            ->required(),
                        TextInput::make('email')
                            ->label(__('Email'))
                            ->email()
                            ->maxLength(190),
                        TextInput::make('password')
                            ->label(__('Password'))
                            ->password()
                            ->rule(Password::default())
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $owner = $this->reseller();
                        // One spelling of a number, as everywhere else: +8801…, 01… and 01…-… are the same person.
                        $phone = Phone::normalize((string) $data['phone']);
                        $email = filled($data['email'] ?? null) ? trim((string) $data['email']) : null;

                        // Login matches by phone OR email, so both must be
                        // unique in this company or the login is ambiguous.
                        $taken = app(CustomerAccountService::class)->findByPhone($phone) !== null
                            || ($email !== null && Customer::query()
                                ->where('company_id', $owner->company_id)
                                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                                ->exists());

                        if ($taken) {
                            throw ValidationException::withMessages([
                                'phone' => __('This phone or email already has an account.'),
                            ]);
                        }

                        $staff = new Customer([
                            'name' => trim((string) $data['name']),
                            'phone' => $phone,
                            'email' => $email,
                            'reseller_status' => 'none',
                            'is_active' => true,
                        ]);
                        $staff->company_id = $owner->company_id;
                        $staff->forceFill(['password' => Hash::make((string) $data['password'])])->save();

                        ResellerStaff::query()->create([
                            'company_id' => $owner->company_id,
                            'reseller_customer_id' => $owner->getKey(),
                            'customer_id' => $staff->getKey(),
                            'is_active' => true,
                        ]);

                        Notification::make()
                            ->success()
                            ->title(__('Staff added'))
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('toggleStaff')
                    ->label(fn (ResellerStaff $record): string => $record->is_active ? __('Turn off') : __('Turn on'))
                    ->icon(Heroicon::OutlinedPower)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->requiresConfirmation()
                    ->action(function (ResellerStaff $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->success()
                            ->title($record->is_active ? __('Staff login turned on') : __('Staff login turned off'))
                            ->send();
                    }),
                Action::make('resetStaffPassword')
                    ->label(__('New password'))
                    ->icon(Heroicon::OutlinedKey)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->schema([
                        TextInput::make('password')
                            ->label(__('New password'))
                            ->password()
                            ->rule(Password::default())
                            ->required(),
                    ])
                    ->modalSubmitActionLabel(__('Set password'))
                    ->action(function (ResellerStaff $record, array $data): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        $staff = $record->staff;

                        // Somebody who has become a reseller owns their account now: their former employer cannot set its password.
                        if (! $staff instanceof Customer || $staff->isReseller()) {
                            Notification::make()->danger()
                                ->title(__('This person now has a reseller account of their own, so you cannot change their password.'))
                                ->send();

                            return;
                        }

                        // Signs their other devices out as well.
                        app(CustomerAccountService::class)->updatePassword($staff, (string) $data['password']);

                        Notification::make()
                            ->success()
                            ->title(__('Password changed'))
                            ->send();
                    }),
            ])
            ->paginated(false);
    }
}
