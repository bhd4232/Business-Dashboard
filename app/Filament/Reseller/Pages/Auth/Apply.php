<?php

namespace App\Filament\Reseller\Pages\Auth;

use App\Models\Company;
use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\CustomerAccountService;
use App\Services\ResellerReferralService;
use App\Support\ResellerTerms;
use App\Support\StorefrontApi\Phone;
use Closure;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Events\Registered;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * "Become a reseller". A phone that already belongs to a customer is reused
 * rather than duplicated, so someone with past storefront orders isn't asked
 * to start over, and re-applying never downgrades an already-approved
 * reseller. The form also sets a password, so approval alone is enough to
 * log into the portal (owner's answer, §2.1 Q4).
 *
 * Because the application takes over that customer record and sets its
 * password, the applicant first proves the number is theirs with a 6-digit
 * SMS code (owner decision 2026-10-12). A brand-new number needs no code.
 * Without an SMS gateway an existing number can't be proven, so the form
 * says to contact the store instead of taking the record over.
 */
class Apply extends BaseRegister
{
    protected const PENDING_SESSION_KEY = 'reseller-apply-pending';

    /** The phone a code was sent to; null while the details step is shown. */
    public ?string $verifyingPhone = null;

    /** @var array<string, ?Customer> leaders looked up in this request, by code */
    protected array $referrers = [];

    public function getTitle(): string
    {
        return __('Become a reseller');
    }

    public function getHeading(): string
    {
        return __('Become a reseller');
    }

    public function form(Schema $schema): Schema
    {
        // Both steps are in one schema and switched by visibility, so the
        // form follows $verifyingPhone on the very next render.
        $detailsStep = fn (): bool => $this->verifyingPhone === null;
        $codeStep = fn (): bool => $this->verifyingPhone !== null;

        return $schema
            ->components([
                $this->getNameFormComponent()->visible($detailsStep),
                $this->getPhoneFormComponent()->visible($detailsStep),
                $this->getBusinessNameFormComponent()->visible($detailsStep),
                $this->getNoteFormComponent()->visible($detailsStep),
                $this->getPasswordFormComponent()->visible($detailsStep),
                $this->getPasswordConfirmationFormComponent()->visible($detailsStep),
                ...$this->teamFormComponents($detailsStep),
                ...$this->termsFormComponents($detailsStep),
                TextInput::make('code')
                    ->label(__('Verification code'))
                    // info-tip:keep (live status: confirms which phone the code went to)
                    ->helperText(fn (): string => __('This number already belongs to a customer of the store, so we sent a 6-digit code by SMS to :phone. It expires in :minutes minutes.', ['phone' => (string) $this->verifyingPhone, 'minutes' => CustomerAccountService::REGISTRATION_CODE_MINUTES]))
                    ->required()
                    ->rule('digits:6')
                    ->inputMode('numeric')
                    ->autofocus()
                    ->visible($codeStep),
            ]);
    }

    /**
     * A team leader's referral (21_RESELLER_TEAM_REFERRAL_PLAN.md §4): whoever comes by a leader's link, or types a
     * leader's code, joins that team. Nothing is asked and no notice is shown (owner decisions 2026-12-23 and -24);
     * what a team means for the price is in the team terms. Only shown while the company uses the program.
     *
     * @return list<Component>
     */
    protected function teamFormComponents(Closure $detailsStep): array
    {
        $programOn = fn (): bool => $detailsStep() && app(ResellerReferralService::class)->enabled($this->company()[0]);

        return [
            TextInput::make('referral_code')
                ->label(__('Referral code (optional)'))
                ->infoTip(__('If a team leader gave you a code, write it here. A leader\'s link fills it in by itself.'))
                ->default(fn (): ?string => $this->rememberedCode())
                ->maxLength(255)
                ->live(onBlur: true)
                // Another leader's code may replace the one from the link; an emptied box goes back to the link's.
                ->afterStateUpdated(function (Set $set, ?string $state, ?string $old): void {
                    if (blank($state)) {
                        $set('referral_code', $state = $this->rememberedCode());
                    }

                    // A tick given for one set of terms never carries over to another.
                    if ($this->inTeam($old) !== $this->inTeam($state)) {
                        $set('terms', false);
                    }
                })
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && ! $this->referrer((string) $value)) {
                        $fail(__('This referral code was not found. Correct it or leave the box empty.'));
                    }
                })
                ->visible($programOn),
        ];
    }

    /**
     * One tick for the terms, each set in a pop-up behind its words: the reseller terms for everyone, and the team
     * terms too for someone applying through a leader's link or code (owner requests 2026-12-24).
     *
     * @return list<Component>
     */
    protected function termsFormComponents(Closure $detailsStep): array
    {
        return [
            Checkbox::make('terms')
                ->label(fn (Get $get): HtmlString => $this->termsLabel($this->inTeam($get('referral_code'))))
                ->validationAttribute(__('terms and conditions'))
                ->accepted()
                ->validationMessages(['accepted' => __('Agree to the terms and conditions to apply.')])
                ->visible($detailsStep),
            View::make('filament.reseller.pages.partials.terms-popup')
                ->key('resellerTerms')
                ->viewData(fn (): array => ['id' => 'reseller-terms', 'heading' => __('Reseller terms and conditions'), 'rules' => ResellerTerms::reseller(...$this->company())])
                ->visible($detailsStep),
            View::make('filament.reseller.pages.partials.terms-popup')
                ->key('resellerTeamTerms')
                ->viewData(fn (): array => ['id' => 'reseller-team-terms', 'heading' => __('Reseller team terms and conditions'), 'rules' => ResellerTerms::team($this->company()[1])])
                ->visible(fn (Get $get): bool => $detailsStep() && $this->inTeam($get('referral_code'))),
        ];
    }

    protected function termsLabel(bool $team): HtmlString
    {
        $link = fn (string $modal, string $words): string => '<button type="button" class="font-semibold text-primary-600 underline dark:text-primary-400"'
            .' data-terms-link="'.$modal.'" x-on:click.prevent.stop="$dispatch(\'open-modal\', { id: \''.$modal.'\' })">'.e($words).'</button>';

        return new HtmlString($team
            ? strtr(e(__('I agree to the :terms and the :team')), [
                ':terms' => $link('reseller-terms', __('reseller terms and conditions')),
                ':team' => $link('reseller-team-terms', __('reseller team terms and conditions')),
            ])
            : strtr(e(__('I agree to the :terms')), [':terms' => $link('reseller-terms', __('terms and conditions'))]));
    }

    /** Whether this code puts the applicant in a leader's team. */
    protected function inTeam(?string $code): bool
    {
        return app(ResellerReferralService::class)->enabled($this->company()[0]) && $this->referrer($code) !== null;
    }

    /** The code of the last leader's link opened, while that leader still leads (otherwise the form starts empty). */
    protected function rememberedCode(): ?string
    {
        $referrals = app(ResellerReferralService::class);
        $code = $referrals->remembered(request());

        return $referrals->leaderFor($this->company()[0], $code) ? $code : null;
    }

    /** The leader behind a typed or remembered code. Looking up is limited, so codes cannot be tried one after another. */
    protected function referrer(?string $code): ?Customer
    {
        $code = ResellerReferralService::normalizeCode($code);

        if ($code === '') {
            return null;
        }

        if (! array_key_exists($code, $this->referrers)) {
            $this->referrers[$code] = RateLimiter::attempt(
                'reseller-referral-lookup:'.request()->ip(),
                60,
                fn (): Customer|false => app(ResellerReferralService::class)->leaderFor($this->company()[0], $code) ?? false,
            ) ?: null;
        }

        return $this->referrers[$code];
    }

    protected function getPhoneFormComponent(): Component
    {
        return TextInput::make('phone')
            ->label(__('Phone'))
            ->required()
            ->maxLength(40);
    }

    protected function getBusinessNameFormComponent(): Component
    {
        return TextInput::make('business_name')
            ->label(__('Business name'))
            ->required()
            ->maxLength(255);
    }

    protected function getNoteFormComponent(): Component
    {
        return Textarea::make('note')
            ->label(__('Note (optional)'))
            ->maxLength(1000);
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label(__('Password'))
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->required()
            ->rule(Password::default())
            ->same('passwordConfirmation')
            ->validationAttribute(__('password'));
    }

    public function register(): ?RegistrationResponse
    {
        try {
            $this->rateLimit($this->verifyingPhone === null ? 3 : 10);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        if ($this->verifyingPhone !== null) {
            return $this->verifyCodeAndApply();
        }

        $data = $this->form->getState();
        $data['phone'] = Phone::normalize($data['phone']);
        [$company, $setting] = $this->company();
        $accounts = app(CustomerAccountService::class);

        switch ($accounts->applicationVerification($setting, $data['phone'])) {
            case CustomerAccountService::VERIFY_UNAVAILABLE:
                throw ValidationException::withMessages([
                    'data.phone' => __('This phone number already belongs to a customer of the store, and it can\'t be verified by SMS right now. Please contact the store to become a reseller.'),
                ]);

            case CustomerAccountService::VERIFY_SMS:
                if (! $accounts->sendRegistrationCode($company, $setting, $data['phone'])) {
                    throw ValidationException::withMessages([
                        'data.phone' => __('We couldn\'t send a verification code to this number. Please try again later.'),
                    ]);
                }

                // Only the hash of the password waits in the session.
                session()->put(self::PENDING_SESSION_KEY, [
                    ...Arr::except($data, ['password', 'passwordConfirmation']),
                    'password_hash' => Hash::make($data['password']),
                ]);
                $this->verifyingPhone = $data['phone'];
                $this->form->fill();

                Notification::make()->title(__('We sent a 6-digit code to your phone. Enter it to finish applying.'))->success()->send();

                return null;
        }

        return $this->completeApplication($data);
    }

    protected function verifyCodeAndApply(): ?RegistrationResponse
    {
        $pending = session()->get(self::PENDING_SESSION_KEY);

        if (! is_array($pending)) {
            $this->startOver();

            return null;
        }

        $data = $this->form->getState();
        [$company] = $this->company();

        if (! app(CustomerAccountService::class)->verifyRegistrationCode($company, $pending['phone'], (string) $data['code'])) {
            throw ValidationException::withMessages([
                'data.code' => __('That code is invalid or has expired. Request a new code and try again.'),
            ]);
        }

        session()->forget(self::PENDING_SESSION_KEY);

        // Staff switched this reseller off: proving the phone does not switch them back on, set a password or sign them in.
        $existing = app(CustomerAccountService::class)->findByPhone($pending['phone']);

        if ($existing?->isReseller() && ! $existing->is_active) {
            Notification::make()->danger()->persistent()
                ->title(__('This reseller account is switched off. Please contact the store.'))
                ->send();
            $this->startOver();

            return null;
        }

        return $this->completeApplication($pending);
    }

    /** What Filament does after a sign-up: create, announce, sign in. */
    protected function completeApplication(#[SensitiveParameter] array $data): RegistrationResponse
    {
        $customer = $this->wrapInDatabaseTransaction(fn (): Model => $this->handleRegistration($data));

        event(new Registered($customer));

        $this->sendEmailVerificationNotification($customer);

        Filament::auth()->login($customer);

        session()->regenerate();

        return app(RegistrationResponse::class);
    }

    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        $customer = app(CustomerAccountService::class)->findByPhone($data['phone']) ?? new Customer(['phone' => $data['phone']]);
        $existing = $customer->exists;
        $switchedOff = $existing && $customer->isReseller() && ! $customer->is_active;

        $customer->fill([
            'name' => $data['name'],
            'business_name' => $data['business_name'],
            'reseller_note' => $data['note'] ?? null,
            'reseller_status' => $customer->reseller_status === 'approved' ? 'approved' : 'pending',
            'customer_type' => $customer->customer_type ?: 'reseller',
            'customer_source' => $customer->customer_source ?: 'website',
            'opening_balance' => $customer->opening_balance ?? 0,
            // A reseller staff switched off stays off: applying again does not switch them back on.
            'is_active' => ! $switchedOff,
        ]);
        $customer->password = $data['password_hash'] ?? Hash::make($data['password']);

        $this->joinTeam($customer, $data);

        if ($existing) {
            // A new password signs the other devices out (see CustomerAccountService::resetPassword()).
            $customer->remember_token = Str::random(60);
        }

        $customer->save();

        return $customer;
    }

    /** The leader behind the typed code, else behind the link opened, is written with this application, once and for all. */
    protected function joinTeam(Customer $customer, array $data): void
    {
        $referrals = app(ResellerReferralService::class);
        $byLinkCode = $referrals->remembered(request());
        $code = filled($data['referral_code'] ?? null) ? ResellerReferralService::normalizeCode($data['referral_code']) : $byLinkCode;

        if ($leader = $referrals->leaderFor($this->company()[0], $code)) {
            $customer->company_id ??= $leader->company_id;
            $referrals->attach($customer, $leader, $code === $byLinkCode ? ResellerReferralService::SOURCE_LINK : ResellerReferralService::SOURCE_CODE, request());
        }

        $referrals->forget();
    }

    /** Sends the code again (at most once a minute, see sendRegistrationCode()). */
    public function resendCode(): void
    {
        $pending = session()->get(self::PENDING_SESSION_KEY);

        if (! is_array($pending)) {
            $this->startOver();

            return;
        }

        [$company, $setting] = $this->company();
        $sent = app(CustomerAccountService::class)->sendRegistrationCode($company, $setting, $pending['phone']);

        Notification::make()
            ->title($sent ? __('We sent a 6-digit code to your phone. Enter it to finish applying.') : __('We couldn\'t send a verification code to this number. Please try again later.'))
            ->color($sent ? 'success' : 'danger')
            ->send();
    }

    /** Back to the details step, e.g. to correct the phone number. */
    public function startOver(): void
    {
        session()->forget(self::PENDING_SESSION_KEY);
        $this->verifyingPhone = null;
        $this->form->fill();
    }

    public function getRegisterFormAction(): Action
    {
        return parent::getRegisterFormAction()
            ->label($this->verifyingPhone === null ? __('Sign up') : __('Verify and apply'));
    }

    protected function getFormActions(): array
    {
        if ($this->verifyingPhone === null) {
            return [$this->getRegisterFormAction()];
        }

        return [
            $this->getRegisterFormAction(),
            Action::make('resendCode')->label(__('Send a new code'))->link()->action('resendCode'),
            Action::make('startOver')->label(__('Use a different number'))->link()->action('startOver'),
        ];
    }

    /**
     * The company the portal host resolved to and its storefront settings (a
     * blank one when it has none yet, which simply has no SMS gateway).
     *
     * @return array{0: Company, 1: StorefrontSetting}
     */
    protected function company(): array
    {
        $company = app(CompanyContext::class)->company();

        abort_unless($company instanceof Company, 404);

        return [$company, $company->storefrontSetting ?? new StorefrontSetting];
    }
}
