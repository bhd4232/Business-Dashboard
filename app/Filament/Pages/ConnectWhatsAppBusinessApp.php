<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Models\Company;
use App\Models\ConversationChannel;
use App\Services\CompanyContext;
use App\Services\Meta\EmbeddedSignupService;
use App\Services\Meta\EmbeddedSignupSettingsService;
use App\Services\Meta\MetaGraphException;
use App\Services\Meta\MetaGraphService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ConnectWhatsAppBusinessApp extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Connect WhatsApp App';

    protected static ?string $title = 'Connect WhatsApp Business App';

    protected string $view = 'filament.pages.connect-whats-app-business-app';

    public array $settings = [];

    public static function getNavigationLabel(): string
    {
        return __('Connect WhatsApp App');
    }

    public function getTitle(): string
    {
        return __('Connect WhatsApp Business App');
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public function mount(EmbeddedSignupSettingsService $service): void
    {
        $company = $this->company();
        abort_unless($company !== null, 404);

        $this->settings = $service->all($company);
        $this->settings['app_secret'] = ''; // never round-trip the stored secret to the browser
        $this->settings['has_app_secret'] = filled($service->all($company)['app_secret']);
        $this->settings['ready'] = $service->isConfigured($company);
        $this->settings['graph_api_version'] = app(MetaGraphService::class)->version();
    }

    public function save(EmbeddedSignupSettingsService $service): void
    {
        $this->validate([
            'settings.app_id' => ['required', 'string', 'max:100'],
            // config_id is deliberately optional here: it is only obtainable from
            // Meta after Embedded Signup / Tech Provider App Review is approved,
            // so the App ID/Secret/verify token must be saveable on their own first.
            'settings.config_id' => ['nullable', 'string', 'max:100'],
            'settings.verify_token' => ['required', 'string', 'max:255'],
            'settings.app_secret' => ['nullable', 'string', 'max:255'],
        ]);

        $company = $this->company();
        abort_unless($company !== null, 404);

        $service->save($company, $this->settings);

        $fresh = $service->all($company->fresh());
        $this->settings = array_merge($this->settings, $fresh);
        $this->settings['has_app_secret'] = filled($fresh['app_secret']);
        $this->settings['app_secret'] = '';
        $this->settings['ready'] = $service->isConfigured($company->fresh());

        Notification::make()->title(__('Embedded Signup settings saved'))->success()->send();
    }

    /**
     * Called from the page's JS once Meta's Embedded Signup popup finishes.
     * A normal same-origin Livewire call - CSRF-protected automatically, no
     * separate webhook-style route needed. The Business App finish message can
     * leave out the phone number ID; it is then read from the account.
     */
    public function completeEmbeddedSignup(string $code, string $wabaId, string $phoneNumberId = '', ?string $businessName = null): void
    {
        $company = $this->company();
        abort_unless($company !== null, 404);

        $wabaId = trim($wabaId);

        // Meta's popup reports the account through a separate window message.
        // When it never reaches the page nothing can be connected, so stop
        // here with a clear reason instead of saving a channel with no IDs.
        if ($code === '' || $wabaId === '') {
            Notification::make()
                ->title(__('Could not complete the connection'))
                ->body(__('Meta did not send the WhatsApp Business Account ID back to this page. Finish every step in the Meta popup, then try again. If it keeps happening, allow pop-ups for this site and check that the ERP domain is in the Meta app\'s App Domains.'))
                ->danger()
                ->send();

            return;
        }

        try {
            $result = app(EmbeddedSignupService::class)->complete($company, $code, $wabaId, $phoneNumberId, $businessName);
        } catch (MetaGraphException $exception) {
            Notification::make()->title(__('Could not complete the connection'))->danger()->body($exception->getMessage())->send();

            return;
        }

        $numbers = collect($result['channels'])
            ->map(fn (ConversationChannel $channel): string => (string) ($channel->businessAppSync()['display_phone_number'] ?? $channel->external_id))
            ->implode(', ');

        if ($result['problems'] !== []) {
            Notification::make()
                ->title(__('Connected, but the sync did not start'))
                ->body(e($numbers.': '.implode(' ', $result['problems']).' '.__('Press Request sync below within 24 hours of connecting.')))
                ->warning()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title(__('WhatsApp Business App connected'))
            ->body(e(__('Number linked (:id). Contacts and up to 180 days of chat history were requested from Meta and arrive over the next few minutes. Keep the WhatsApp Business app open on the phone.', ['id' => $numbers])))
            ->success()
            ->send();
    }

    /** The "Request sync" button: for a connection whose contacts or history were not asked for. */
    public function requestSync(int $channelId): void
    {
        $channel = $this->businessAppChannels()->firstWhere('id', $channelId);
        abort_unless($channel instanceof ConversationChannel, 404);

        $problems = app(EmbeddedSignupService::class)->requestSync($channel);

        if ($problems !== []) {
            Notification::make()->title(__('The sync did not start'))->body(e(implode(' ', $problems)))->danger()->persistent()->send();

            return;
        }

        Notification::make()->title(__('Sync requested. Contacts and chats arrive over the next few minutes.'))->success()->send();
    }

    /**
     * Meta's window was closed early or showed an error. What Meta said is put on
     * screen: it is the only clue to why a number could not be connected.
     */
    public function reportSignupProblem(?string $step = null, ?string $message = null, ?string $errorCode = null, ?string $sessionId = null): void
    {
        [$step, $message, $errorCode, $sessionId] = array_map(
            fn (?string $value): ?string => filled($value) ? Str::limit(trim($value), 300) : null,
            [$step, $message, $errorCode, $sessionId],
        );

        Log::warning('WhatsApp Business App signup did not finish.', [
            'company_id' => $this->company()?->getKey(),
            'step' => $step,
            'error' => $message,
            'error_code' => $errorCode,
            'meta_session_id' => $sessionId,
        ]);

        $details = array_filter([
            $message,
            $step ? __('Stopped at step: :step', ['step' => $step]) : null,
            $errorCode ? __('Error code: :code', ['code' => $errorCode]) : null,
            $sessionId ? __('Session ID: :id', ['id' => $sessionId]) : null,
        ]);

        Notification::make()
            ->title(__('Meta\'s window closed before finishing'))
            ->body(e(implode(' · ', $details)))
            ->warning()
            ->persistent()
            ->send();
    }

    /** @return Collection<int, ConversationChannel> numbers this company connected through Meta */
    protected function businessAppChannels(): Collection
    {
        $company = $this->company();

        if ($company === null) {
            return collect();
        }

        return ConversationChannel::withoutGlobalScopes()->withoutTrashed()
            ->where('company_id', $company->getKey())
            ->where('provider', 'whatsapp')
            ->where('connection_type', 'coexistence')
            ->orderBy('id')
            ->get();
    }

    protected function getViewData(): array
    {
        return ['businessAppChannels' => $this->businessAppChannels()];
    }

    /** Falls back to the default company when "All Companies" is selected. */
    protected function company(): ?Company
    {
        return app(CompanyContext::class)->company() ?? Company::defaultCompany();
    }
}
