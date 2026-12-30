<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Jobs\RefreshWhatsAppWebNamesJob;
use App\Models\Company;
use App\Models\ConversationChannel;
use App\Models\ConversationMessage;
use App\Models\WhatsAppContact;
use App\Services\CompanyContext;
use App\Services\WhatsAppWeb\WhatsAppWebBridgeClient;
use App\Services\WhatsAppWeb\WhatsAppWebBridgeException;
use App\Services\WhatsAppWeb\WhatsAppWebSender;
use App\Services\WhatsAppWeb\WhatsAppWebSettingsService;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Links the WhatsApp Business App the way web.whatsapp.com does - by
 * scanning a QR code - through the self-hosted whatsapp-bridge service, and
 * archives every chat (full history + live) into the ERP. The archive is
 * independent of WhatsApp: logging out, deleting the channel or the number
 * being banned never removes archived conversations, messages or contacts.
 * Replies from the ERP are off for a number until a super admin turns them on
 * and accepts the risk (docs/whatsapp-web-rules.md).
 */
class WhatsAppWebLogin extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.whats-app-web-login';

    public array $settings = [];

    public string $deviceName = '';

    /** @var array<int, array<string, mixed>> Live bridge state per channel id. */
    public array $live = [];

    public static function getNavigationLabel(): string
    {
        return __('WhatsApp Web Login');
    }

    public function getTitle(): string
    {
        return __('WhatsApp Web Login (QR)');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('WhatsApp Web Login (QR)'),
            __('Link a WhatsApp Business number by QR. Chats are archived into the CRM Inbox. The connection is read-only until you turn replies on for a number.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-wa-web-page'];
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public function mount(WhatsAppWebSettingsService $service): void
    {
        $company = $this->company();
        abort_unless($company !== null, 404);

        $this->fillSettings($service, $company);
        $this->refreshStatuses();
    }

    public function saveSettings(WhatsAppWebSettingsService $service): void
    {
        $this->validate([
            'settings.bridge_url' => ['required', 'url:http,https', 'max:255'],
            'settings.api_key' => [($this->settings['has_api_key'] ?? false) ? 'nullable' : 'required', 'string', 'min:24', 'max:255'],
        ]);

        $company = $this->company();
        abort_unless($company !== null, 404);

        $service->save($company, $this->settings);
        $this->fillSettings($service, $company->fresh());

        Notification::make()->title(__('WhatsApp Web bridge settings saved'))->success()->send();
    }

    public function enableRepliesAction(): Action
    {
        return Action::make('enableReplies')
            ->label(__('Turn on replies from the ERP'))
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->size('sm')
            ->modalHeading(__('Turn on replies from the ERP?'))
            ->modalDescription(__('WhatsApp does not allow this kind of connection. The limits here lower the chance of trouble but cannot remove it: the number can be restricted or banned, and a banned number may never come back.'))
            ->modalSubmitActionLabel(__('Turn on'))
            ->schema([
                Checkbox::make('accept')
                    ->label(__('I understand that this number can be restricted or permanently banned, and I accept that risk.'))
                    ->accepted()
                    ->validationMessages(['accepted' => __('Tick the box to turn replies on.')]),
            ])
            ->action(fn (array $arguments) => $this->changeSending(
                (int) $arguments['channel'],
                fn (WhatsAppWebSender $sender, ConversationChannel $channel) => $sender->turnOn($channel, Auth::user()),
                __('Replies from the ERP are on'),
            ));
    }

    public function disableRepliesAction(): Action
    {
        return Action::make('disableReplies')
            ->label(__('Turn off replies'))
            ->icon(Heroicon::OutlinedPauseCircle)
            ->color('gray')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(__('Turn off replies from the ERP?'))
            ->modalDescription(__('The number goes back to read-only, including the AI auto-reply.'))
            ->action(fn (array $arguments) => $this->changeSending(
                (int) $arguments['channel'],
                fn (WhatsAppWebSender $sender, ConversationChannel $channel) => $sender->turnOff($channel),
                __('Replies from the ERP are off'),
            ));
    }

    public function enableAiAction(): Action
    {
        return Action::make('enableAi')
            ->label(__('Turn on AI auto-reply'))
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(__('Turn on AI auto-reply for this number?'))
            ->modalDescription(__('The AI answers customers who write to this number, within 24 hours of their message and within the sending limits. It never writes first. Automatic replies on this connection add to the risk of a ban. The AI agent itself is set up in Integrations → Auto Messaging.'))
            ->action(fn (array $arguments) => $this->changeSending(
                (int) $arguments['channel'],
                fn (WhatsAppWebSender $sender, ConversationChannel $channel) => $channel->web_send_enabled
                    ? $channel->forceFill(['web_ai_enabled' => true])->save()
                    : null,
                __('AI auto-reply is on'),
            ));
    }

    public function disableAiAction(): Action
    {
        return Action::make('disableAi')
            ->label(__('Turn off AI auto-reply'))
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->size('sm')
            ->action(fn (array $arguments) => $this->changeSending(
                (int) $arguments['channel'],
                fn (WhatsAppWebSender $sender, ConversationChannel $channel) => $channel->forceFill(['web_ai_enabled' => false])->save(),
                __('AI auto-reply is off'),
            ));
    }

    public function resumeSendingAction(): Action
    {
        return Action::make('resumeSending')
            ->label(__('Resume sending'))
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('warning')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(__('Resume sending?'))
            ->modalDescription(__('First find out why it stopped. If WhatsApp warned or restricted the number, wait some days: sending again too soon is how a number gets banned.'))
            ->action(fn (array $arguments) => $this->changeSending(
                (int) $arguments['channel'],
                fn (WhatsAppWebSender $sender, ConversationChannel $channel) => $sender->resume($channel),
                __('Sending resumed'),
            ));
    }

    public function sendLimitsAction(): Action
    {
        return Action::make('sendLimits')
            ->label(__('Sending limits'))
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->size('sm')
            ->modalHeading(__('Sending limits'))
            ->modalSubmitActionLabel(__('Save changes'))
            ->fillForm(fn (array $arguments): array => $this->findChannel((int) $arguments['channel'])->webSendLimits())
            ->schema(collect([
                'gap_seconds' => [__('Seconds between messages'), __('The shortest pause between two messages. Between different customers the pause is up to twice this.')],
                'per_hour' => [__('Messages per hour'), __('More than this waits for the next hour.')],
                'per_day' => [__('Messages per day'), __('More than this waits for the next day. A message that waits over 30 minutes is not sent.')],
            ])->map(fn (array $text, string $key) => TextInput::make($key)
                ->label($text[0])
                ->infoTip($text[1])
                ->integer()
                ->minValue(ConversationChannel::WEB_SEND_LIMITS[$key][0])
                ->maxValue(ConversationChannel::WEB_SEND_LIMITS[$key][1])
                ->required())->values()->all())
            ->action(fn (array $data, array $arguments) => $this->changeSending(
                (int) $arguments['channel'],
                fn (WhatsAppWebSender $sender, ConversationChannel $channel) => $channel->forceFill(['web_send_limits' => array_map('intval', $data)])->save(),
                __('Sending limits saved'),
            ));
    }

    protected function changeSending(int $channelId, callable $change, string $done): void
    {
        abort_unless(static::canAccess(), 403);
        $channel = $this->findChannel($channelId);

        try {
            $change(app(WhatsAppWebSender::class), $channel);
        } catch (WhatsAppWebBridgeException $exception) {
            Notification::make()->title(__('Could not reach the bridge'))->body($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($done)->success()->send();
    }

    /** Creates a new archive channel and asks the bridge for a QR code. */
    public function linkDevice(): void
    {
        $this->validate(['deviceName' => ['required', 'string', 'max:100']]);

        $company = $this->company();
        abort_unless($company !== null, 404);

        $channel = ConversationChannel::query()->create([
            'company_id' => $company->getKey(),
            'provider' => 'whatsapp',
            'connection_type' => 'web',
            'web_status' => 'pending',
            // Bridge session id; never a Meta phone_number_id.
            'external_id' => 'web-'.Str::lower((string) Str::ulid()),
            'display_name' => trim($this->deviceName),
            // HMAC secret the bridge signs every webhook with.
            'app_secret' => Str::random(48),
            'auto_create_leads' => true,
            'is_active' => true,
        ]);

        $this->deviceName = '';
        $this->connect($channel->getKey());
    }

    /** Starts / restarts the bridge session (shows a fresh QR code when not linked). */
    public function connect(int $channelId): void
    {
        $channel = $this->findChannel($channelId);
        $bridge = app(WhatsAppWebBridgeClient::class);

        try {
            $this->live[$channel->getKey()] = $bridge->connect($channel);
            $this->syncLocalStatus($channel, $this->live[$channel->getKey()]);
        } catch (WhatsAppWebBridgeException $exception) {
            Notification::make()->title(__('Could not start WhatsApp Web'))->body($exception->getMessage())->danger()->send();
        }
    }

    /** Unlinks the device from WhatsApp. Archived chats stay in the ERP. */
    public function logout(int $channelId): void
    {
        $channel = $this->findChannel($channelId);
        $bridge = app(WhatsAppWebBridgeClient::class);

        try {
            $bridge->logout($channel);
        } catch (WhatsAppWebBridgeException $exception) {
            Notification::make()->title(__('Could not log out on the bridge'))->body($exception->getMessage())->warning()->send();
        }

        $channel->forceFill(['web_status' => 'logged_out', 'web_disconnected_at' => now()])->saveQuietly();
        unset($this->live[$channel->getKey()]);

        Notification::make()
            ->title(__('WhatsApp Web logged out'))
            ->body(__('All archived chats, messages and contacts are kept in the ERP.'))
            ->success()
            ->send();
    }

    /** Gives chats without a name the name WhatsApp shared for their contact (runs in the background). */
    public function refreshNames(int $channelId): void
    {
        $channel = $this->findChannel($channelId);

        RefreshWhatsAppWebNamesJob::dispatch($channel->getKey());

        Notification::make()
            ->title(__('Looking up missing names'))
            ->body(__('Chats without a name get the name WhatsApp shares for that contact. This runs in the background and can take a few minutes.'))
            ->success()
            ->send();
    }

    /** Polled by the page while a QR code is on screen or a sync is running. */
    public function refreshStatuses(): void
    {
        $company = $this->company();

        if (! $company || ! app(WhatsAppWebSettingsService::class)->isConfigured($company)) {
            return;
        }

        $bridge = app(WhatsAppWebBridgeClient::class);

        foreach ($this->channels() as $channel) {
            if (in_array($channel->web_status, ['logged_out', 'banned'], true) && ! isset($this->live[$channel->getKey()])) {
                continue;
            }

            try {
                $state = $bridge->status($channel);
            } catch (WhatsAppWebBridgeException) {
                $state = null;
            }

            if ($state === null) {
                unset($this->live[$channel->getKey()]);

                continue;
            }

            $this->live[$channel->getKey()] = $state;
            $this->syncLocalStatus($channel, $state);
        }
    }

    /** Mirrors a reportable live bridge state locally in case its webhook is still queued. */
    protected function syncLocalStatus(ConversationChannel $channel, array $state): void
    {
        $status = (string) ($state['status'] ?? '');

        if (! array_key_exists($status, ConversationChannel::WEB_STATUSES) || $channel->web_status === $status) {
            return;
        }

        $phone = preg_replace('/\D+/', '', (string) ($state['phone'] ?? ''));

        $channel->forceFill(array_filter([
            'web_status' => $status,
            'web_phone' => $phone !== '' ? $phone : null,
            'web_connected_at' => $status === 'connected' ? now() : null,
        ]))->saveQuietly();
    }

    public function shouldPoll(): bool
    {
        return collect($this->live)->contains(fn (array $state): bool => in_array($state['status'] ?? null, ['starting', 'qr', 'connecting', 'reconnecting'], true)
            || (($state['status'] ?? null) === 'connected' && ($state['history_progress'] ?? 100) < 100));
    }

    /** @return Collection<int, ConversationChannel> */
    public function channels(): Collection
    {
        $company = $this->company();

        return ConversationChannel::query()
            ->withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $company?->getKey())
            ->where('connection_type', 'web')
            ->withCount('conversations')
            ->latest('id')
            ->get();
    }

    public function messageCount(ConversationChannel $channel): int
    {
        return ConversationMessage::query()
            ->whereHas('conversation', fn ($query) => $query->withoutGlobalScopes()->where('channel_id', $channel->getKey()))
            ->count();
    }

    public function contactCount(ConversationChannel $channel): int
    {
        return WhatsAppContact::query()->withoutGlobalScopes()->where('channel_id', $channel->getKey())->count();
    }

    protected function findChannel(int $channelId): ConversationChannel
    {
        return ConversationChannel::query()
            ->withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $this->company()?->getKey())
            ->where('connection_type', 'web')
            ->findOrFail($channelId);
    }

    protected function fillSettings(WhatsAppWebSettingsService $service, Company $company): void
    {
        $stored = $service->all($company);

        $this->settings = [
            'bridge_url' => $stored['bridge_url'],
            'api_key' => '', // never round-trip the stored key to the browser
            'has_api_key' => filled($stored['api_key']),
            'ready' => $service->isConfigured($company),
        ];
    }

    /** Falls back to the default company when "All Companies" is selected. */
    protected function company(): ?Company
    {
        return app(CompanyContext::class)->company() ?? Company::defaultCompany();
    }
}
