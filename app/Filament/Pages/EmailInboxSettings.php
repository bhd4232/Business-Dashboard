<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Filament\Pages\Concerns\ManagesEmailRules;
use App\Jobs\ImportImapMailJob;
use App\Models\Company;
use App\Models\EmailAiRun;
use App\Models\EmailImport;
use App\Models\EmailLabel;
use App\Models\EmailMailbox;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\Email\EmailProvider;
use App\Services\Email\EmailUsageService;
use App\Services\Email\Inbox\EmailAutoReplier;
use App\Services\StorefrontNotificationService;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * CRM → Emails → Email inbox settings (owner request 2026-11-02, the approved "Email settings" design): a mailbox's connection (how mail
 * reaches the ERP: the forwarding address, shown once, a new one on request, a test mail), what it sends through, its
 * signature, how the inbox behaves (undo window, matching mail to customers, pictures, alerts) and the company's labels.
 * One page per company; the mailbox shown is picked at the top. Everything re-checks who is asking: Settings access and the
 * company, and only this company's mailboxes, sites and labels are ever read or changed.
 */
class EmailInboxSettings extends Page
{
    use ManagesEmailRules;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'email-inbox';

    protected string $view = 'filament.pages.email-inbox-settings';

    #[Url(as: 'mailbox')]
    public ?int $mailboxId = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Locked]
    public ?int $companyId = null;

    /** The mailbox's forwarding address; it exists only right after it was made, because only its hash is kept. */
    public ?string $forwardingUrl = null;

    public string $labelName = '';

    public string $labelColor = 'blue';

    public ?int $editingLabelId = null;

    public static function getNavigationLabel(): string
    {
        return __('Email inbox settings');
    }

    public function getTitle(): string
    {
        return __('Email inbox settings');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Email inbox settings'),
            __('How this mailbox receives and sends, how the Inbox behaves, and its labels, rules and AI log.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-mail-settings-page'];
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $company = app(CompanyContext::class)->company();

        return (bool) ($user?->canManageSettings() && $company && $user->canAccessCompany((int) $company->getKey()));
    }

    public function mount(): void
    {
        $this->companyId = (int) $this->company()->getKey();
        $this->mailboxId = $this->mailbox()?->getKey();
        $this->fillForm();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importMail')
                ->label(__('Import mail'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => $this->mailbox() !== null)
                ->modalHeading(__('Import mail from another mailbox'))
                ->modalDescription(__('The ERP reads the Inbox and the Sent folder of that mail account over IMAP and copies the mail into this mailbox, with its own dates. Nothing is changed or deleted on the old mail server, and nobody is alerted. The password is used only for this import and is removed when it ends.'))
                ->modalSubmitActionLabel(__('Start import'))
                ->schema(fn (): array => [
                    TextInput::make('username')->label(__('Email address of the old mailbox'))->email()->required()->maxLength(190)
                        ->default(fn (): ?string => $this->mailbox()?->address),
                    TextInput::make('password')->label(__('Password'))->password()->revealable()->required()->maxLength(190),
                    TextInput::make('host')->label(__('Mail server (IMAP)'))->required()->maxLength(190)->default('imap.hostinger.com')
                        ->infoTip(__('Hostinger: imap.hostinger.com. Another provider: the IMAP server name it gives.')),
                    TextInput::make('port')->label(__('Port'))->numeric()->required()->minValue(1)->maxValue(65535)->default(993)
                        ->infoTip(__('993 (secure connection).')),
                ])
                ->action(function (array $data): void {
                    $mailbox = $this->mailbox();

                    if ($mailbox === null || ! static::canAccess()) {
                        return;
                    }

                    if (EmailImport::query()->where('mailbox_id', $mailbox->getKey())->whereIn('status', [EmailImport::QUEUED, EmailImport::RUNNING])->exists()) {
                        Notification::make()->title(__('An import of this mailbox is already running.'))->warning()->send();

                        return;
                    }

                    $import = EmailImport::query()->create([
                        'company_id' => $this->company()->getKey(),
                        'mailbox_id' => $mailbox->getKey(),
                        'user_id' => Auth::id(),
                        'host' => mb_strtolower(trim((string) $data['host'])),
                        'port' => (int) $data['port'],
                        'username' => trim((string) $data['username']),
                        'password' => (string) $data['password'],
                        'status' => EmailImport::QUEUED,
                    ]);

                    ImportImapMailJob::dispatch($import->getKey());
                    unset($this->imports);

                    Notification::make()->title(__('Import started. Progress is shown under Import.'))->success()->send();
                }),
            Action::make('addMailbox')
                ->label(__('Add mailbox'))
                ->icon(Heroicon::OutlinedPlus)
                ->color('gray')
                ->modalHeading(__('Add mailbox'))
                ->modalDescription(__('A mailbox is an email address this company reads in Inbox → Email.'))
                ->modalSubmitActionLabel(__('Add mailbox'))
                ->schema(fn (): array => [
                    TextInput::make('name')->label(__('Name'))->required()->maxLength(120)->placeholder(__('ZamZam Gadget')),
                    TextInput::make('address')->label(__('Email address'))->email()->required()->maxLength(190)
                        ->rule(fn (): \Closure => $this->addressIsFree())
                        ->validationMessages(['unique' => __('This company already has a mailbox with that address.')]),
                    Select::make('storefront_setting_id')->label(__('Sends through the email account of'))
                        ->options(fn (): array => $this->siteOptions())->placeholder(__('The company\'s main site')),
                ])
                ->action(function (array $data): void {
                    $company = $this->company();
                    $mailbox = EmailMailbox::query()->create([
                        'company_id' => $company->getKey(),
                        'name' => trim((string) $data['name']),
                        'address' => mb_strtolower(trim((string) $data['address'])),
                        'storefront_setting_id' => $this->ownSiteId($data['storefront_setting_id'] ?? null),
                        'receive_mode' => EmailMailbox::RECEIVE_WEBHOOK,
                        'is_active' => true,
                    ]);

                    $this->mailboxId = $mailbox->getKey();
                    $this->forwardingUrl = $mailbox->webhookUrl($mailbox->issueToken());
                    unset($this->mailboxes, $this->mailbox);
                    $this->fillForm();

                    Notification::make()->title(__('Mailbox added. Copy its forwarding address now.'))->success()->send();
                }),
        ];
    }

    // --- The mailboxes ----------------------------------------------------------------------------------

    /** @return Collection<int, EmailMailbox> */
    #[Computed]
    public function mailboxes(): Collection
    {
        return EmailMailbox::query()->where('company_id', $this->company()->getKey())->orderBy('id')->get();
    }

    #[Computed]
    public function mailbox(): ?EmailMailbox
    {
        return $this->mailboxes->firstWhere('id', $this->mailboxId) ?? $this->mailboxes->first();
    }

    public function updatedMailboxId(): void
    {
        $this->cancelRule();
        $this->forwardingUrl = null;
        unset($this->mailbox);
        $this->fillForm();
    }

    // --- The form ---------------------------------------------------------------------------------------

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Mailbox'))->columns(2)->schema([
                    TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
                    TextInput::make('address')->label(__('Email address'))->email()->required()->maxLength(190)
                        ->rule(fn (): \Closure => $this->addressIsFree(editing: true))
                        ->validationMessages(['unique' => __('This company already has a mailbox with that address.')]),
                    Toggle::make('is_active')->label(__('Mailbox is on'))->infoTip(__('Off: mail sent to it is refused, and nothing can be sent from it.')),
                ]),
                Section::make(__('Receiving'))->infoTip(__('How mail sent to this address reaches the ERP.'))->schema([
                    Select::make('receive_mode')->label(__('How mail arrives'))->selectablePlaceholder(false)->options([
                        EmailMailbox::RECEIVE_WEBHOOK => __('Instant forwarding (Cloudflare Email Routing)'),
                        EmailMailbox::RECEIVE_NONE => __('Send only (this address sends mail but has no inbox)'),
                    ])->infoTip(__('Cloudflare Email Routing pushes each mail to the ERP the moment it arrives. No mailbox password is stored here.')),
                ]),
                Section::make(__('Sending'))->infoTip(__('Mail leaves through the email account set up in Integrations → Email Setup.'))->schema([
                    Select::make('storefront_setting_id')->label(__('Sends through the email account of'))
                        ->options(fn (): array => $this->siteOptions())->placeholder(__('The company\'s main site')),
                ]),
                Section::make(__('Signature'))->infoTip(__('Added to new messages and replies.'))->schema([
                    Textarea::make('signature')->label(__('Signature'))->rows(4)->maxLength(2000)->placeholder("Sadia, ZamZam Gadget\n01XXXXXXXXX · zamzamgadgetbd.com"),
                    Toggle::make('signature_on_replies')->label(__('Add it to replies too')),
                ]),
                Section::make(__('Inbox behaviour'))->infoTip(__('Applies to everyone who uses this mailbox.'))->columns(2)->schema([
                    Select::make('undo_send_seconds')->label(__('Undo send'))->selectablePlaceholder(false)->options([
                        0 => __('Off (send at once)'),
                        5 => __(':count seconds', ['count' => 5]),
                        10 => __(':count seconds', ['count' => 10]),
                        20 => __(':count seconds', ['count' => 20]),
                        30 => __(':count seconds', ['count' => 30]),
                        60 => __(':count seconds', ['count' => 60]),
                    ])->infoTip(__('Time to take a message back after pressing Send.')),
                    Toggle::make('match_customers')->label(__('Match mail to customers'))->infoTip(__('By the sender\'s email address.')),
                    Toggle::make('load_remote_images')->label(__('Load pictures from the internet'))->infoTip(__('Off keeps tracking pictures out. A picture can still be shown per message.')),
                    Toggle::make('notify')->label(__('Alert staff on new mail'))->infoTip(__('Uses the ERP bell and push notifications. A conversation given to someone alerts only them.')),
                    Select::make('trash_days')->label(__('Empty Trash by itself'))->selectablePlaceholder(false)->options([
                        0 => __('Never (only when someone empties it)'),
                        7 => __('After :count days', ['count' => 7]),
                        30 => __('After :count days', ['count' => 30]),
                        60 => __('After :count days', ['count' => 60]),
                        90 => __('After :count days', ['count' => 90]),
                    ])->infoTip(__('A deleted conversation is removed for good this long after it went to Trash.')),
                    Toggle::make('ai_suggest_reply')->label(__('Let staff ask AI for a reply draft'))->columnSpanFull()->infoTip(__('Adds a "Suggest reply" button to the reply window. Only when someone presses it, the words of that conversation (no files, notes or other customers) go to the AI service set up in Integrations → AI Integration → Auto Messaging. The draft is never sent by itself.')),
                ]),
                Section::make(__('AI answers mail by itself'))->infoTip(__('Use the AI service set up in Integrations → AI Integration → Auto Messaging. Start with Practice: the answers are only written in the log below, nothing is sent.'))->columns(2)->schema([
                    Select::make('ai_auto_reply')->label(__('Automatic replies'))->selectablePlaceholder(false)->columnSpanFull()->options([
                        EmailAutoReplier::MODE_OFF => __('Off'),
                        EmailAutoReplier::MODE_PRACTICE => __('Practice (write answers in the log only)'),
                        EmailAutoReplier::MODE_LIVE => __('Live (the AI sends its answers)'),
                    ])->infoTip(__('Live: nobody reads the answer before it is sent. The AI hands the mail to staff instead of answering when a customer attached a file, mentions a refund, return, complaint, cancellation or legal matter, when it is not sure, when the answer would state a price, number or link that is not in your instructions, and after two AI replies in one conversation. It stays out of a conversation once a person is on it.')),
                    Textarea::make('ai_auto_instructions')->label(__('Your instructions for the AI'))->rows(8)->maxLength(4000)->columnSpanFull()
                        ->placeholder(__('Example: Answer questions about opening hours, the delivery area and how to order. Our shop is open 10am-8pm every day except Friday. Delivery inside Dhaka takes 1-2 days. For anything about an existing order, a price or a discount, hand the mail to staff.'))
                        ->infoTip(__('Write what the AI may answer and the facts it may use. It uses only these words, the business description and brand voice from AI Integration, and the conversation. Anything else goes to staff.')),
                    Select::make('ai_auto_delay_minutes')->label(__('Wait before answering'))->selectablePlaceholder(false)->options([
                        0 => __('No wait'),
                        2 => __(':count minutes', ['count' => 2]),
                        5 => __(':count minutes', ['count' => 5]),
                        15 => __(':count minutes', ['count' => 15]),
                        60 => __(':count minutes', ['count' => 60]),
                    ])->infoTip(__('Gives staff time to answer first, and lets a customer finish writing.')),
                    Select::make('ai_auto_hourly_limit')->label(__('Most automatic replies in one hour'))->selectablePlaceholder(false)->options([
                        5 => 5, 10 => 10, 20 => 20, 50 => 50,
                    ])->infoTip(__('Also at most :count replies to one sender a day.', ['count' => BanglaDigits::number(EmailAutoReplier::MAX_PER_SENDER_PER_DAY)])),
                    Toggle::make('ai_auto_disclose')->label(__('Say that an AI wrote the reply'))->columnSpanFull()->infoTip(__('The reply ends with a short line saying so and that the customer can ask for a person.')),
                ]),
            ]);
    }

    protected function fillForm(): void
    {
        $mailbox = $this->mailbox();

        $this->form->fill($mailbox === null ? [] : [
            'name' => $mailbox->name,
            'address' => $mailbox->address,
            'is_active' => (bool) $mailbox->is_active,
            'receive_mode' => $mailbox->receive_mode,
            'storefront_setting_id' => $mailbox->storefront_setting_id,
            'signature' => (string) $mailbox->signature,
            'signature_on_replies' => (bool) $mailbox->setting('signature_on_replies'),
            'undo_send_seconds' => (int) $mailbox->setting('undo_send_seconds'),
            'match_customers' => (bool) $mailbox->setting('match_customers'),
            'load_remote_images' => (bool) $mailbox->setting('load_remote_images'),
            'notify' => (bool) $mailbox->setting('notify'),
            'trash_days' => (int) $mailbox->setting('trash_days'),
            'ai_suggest_reply' => (bool) $mailbox->setting('ai_suggest_reply'),
            'ai_auto_reply' => $this->autoMode($mailbox->setting('ai_auto_reply')),
            'ai_auto_instructions' => (string) $mailbox->setting('ai_auto_instructions'),
            'ai_auto_delay_minutes' => (int) $mailbox->setting('ai_auto_delay_minutes'),
            'ai_auto_hourly_limit' => (int) $mailbox->setting('ai_auto_hourly_limit'),
            'ai_auto_disclose' => (bool) $mailbox->setting('ai_auto_disclose'),
        ]);
    }

    protected function autoMode(mixed $value): string
    {
        return in_array($value, [EmailAutoReplier::MODE_PRACTICE, EmailAutoReplier::MODE_LIVE], true) ? $value : EmailAutoReplier::MODE_OFF;
    }

    public function save(): void
    {
        $this->company();
        $mailbox = $this->mailbox();

        if ($mailbox === null) {
            return;
        }

        $state = $this->form->getState();

        $mailbox->forceFill([
            'name' => trim((string) $state['name']),
            'address' => mb_strtolower(trim((string) $state['address'])),
            'is_active' => (bool) $state['is_active'],
            'receive_mode' => in_array($state['receive_mode'], [EmailMailbox::RECEIVE_WEBHOOK, EmailMailbox::RECEIVE_NONE], true) ? $state['receive_mode'] : EmailMailbox::RECEIVE_WEBHOOK,
            'storefront_setting_id' => $this->ownSiteId($state['storefront_setting_id'] ?? null),
            'signature' => trim((string) ($state['signature'] ?? '')) ?: null,
            'settings' => [
                ...((array) $mailbox->settings),
                'signature_on_replies' => (bool) $state['signature_on_replies'],
                'undo_send_seconds' => max(0, min(60, (int) $state['undo_send_seconds'])),
                'match_customers' => (bool) $state['match_customers'],
                'load_remote_images' => (bool) $state['load_remote_images'],
                'notify' => (bool) $state['notify'],
                'trash_days' => in_array((int) $state['trash_days'], [0, 7, 30, 60, 90], true) ? (int) $state['trash_days'] : 30,
                'ai_suggest_reply' => (bool) ($state['ai_suggest_reply'] ?? false),
                'ai_auto_reply' => $this->autoMode($state['ai_auto_reply'] ?? null),
                'ai_auto_instructions' => trim((string) ($state['ai_auto_instructions'] ?? '')),
                'ai_auto_delay_minutes' => in_array((int) ($state['ai_auto_delay_minutes'] ?? 5), [0, 2, 5, 15, 60], true) ? (int) $state['ai_auto_delay_minutes'] : 5,
                'ai_auto_hourly_limit' => in_array((int) ($state['ai_auto_hourly_limit'] ?? 10), [5, 10, 20, 50], true) ? (int) $state['ai_auto_hourly_limit'] : 10,
                'ai_auto_disclose' => (bool) ($state['ai_auto_disclose'] ?? true),
            ],
        ])->save();

        unset($this->mailboxes, $this->mailbox);

        Notification::make()->title(__('Changes saved'))->success()->send();
    }

    // --- Connection -------------------------------------------------------------------------------------

    /** A new forwarding address: the old one stops working at once. */
    public function newToken(): void
    {
        $this->company();
        $mailbox = $this->mailbox();

        if ($mailbox === null) {
            return;
        }

        $this->forwardingUrl = $mailbox->webhookUrl($mailbox->issueToken());
        unset($this->mailbox);

        Notification::make()->title(__('New forwarding address made. The old one no longer works.'))->success()->send();
    }

    /** Sends a short mail from the site's email account to this mailbox's address: it should come back into the inbox. */
    public function sendTestMail(): void
    {
        $this->company();
        $mailbox = $this->mailbox();
        $site = $mailbox === null ? null : $this->sendingSite($mailbox);

        if ($mailbox === null) {
            return;
        }

        if ($site === null) {
            Notification::make()->title(__('This company has no site yet, so there is no email account to send through.'))->warning()->send();

            return;
        }

        $error = app(StorefrontNotificationService::class)->sendTestEmail($site, $mailbox->address);

        if ($error === null) {
            Notification::make()->title(__('Test mail sent to :address. It should appear in Inbox → Email in a few seconds.', ['address' => $mailbox->address]))->success()->send();
        } else {
            Notification::make()->title(__('The test mail was not sent: :reason', ['reason' => $error]))->danger()->send();
        }
    }

    /** The email account this mailbox sends through, described. @return array<string, mixed> */
    /** @return Collection<int, EmailImport> The newest mail imports of this mailbox, for the Import card. */
    #[Computed]
    public function imports(): Collection
    {
        $mailbox = $this->mailbox();

        return $mailbox === null ? new Collection : EmailImport::query()
            ->where('company_id', $this->company()->getKey())->where('mailbox_id', $mailbox->getKey())
            ->latest('id')->limit(5)->get();
    }

    /** @return Collection<int, EmailAiRun> The newest "Suggest reply" tries of this mailbox, for the log card. */
    #[Computed]
    public function aiRuns(): Collection
    {
        $mailbox = $this->mailbox();

        return $mailbox === null ? new Collection : EmailAiRun::query()
            ->where('company_id', $this->company()->getKey())->where('mailbox_id', $mailbox->getKey())
            ->with('user:id,name')->latest('id')->limit(30)->get();
    }

    #[Computed]
    public function sending(): array
    {
        $mailbox = $this->mailbox();
        $site = $mailbox === null ? null : $this->sendingSite($mailbox);

        if ($site === null) {
            return ['ready' => false, 'site' => null];
        }

        $provider = EmailProvider::forSetting($site);
        $notifier = app(StorefrontNotificationService::class);
        $usage = app(EmailUsageService::class)->report((int) $this->companyId, $provider->via, 0, EmailUsageService::settingsFor($site));

        return [
            'ready' => $notifier->emailDeliveryAvailable($site),
            'site' => $site,
            'provider' => $provider,
            'port' => data_get($site->notification_credentials, 'mail_port'),
            'from' => $notifier->mailFromAddress($site),
            'sent' => (int) ($usage['totals']['sent'] ?? 0),
            'failed' => (int) ($usage['totals']['failed'] ?? 0),
            'setupUrl' => Integrations::getUrl(['service' => 'email']),
            'deliveryUrl' => EmailDelivery::getUrl(),
        ];
    }

    // --- Labels -----------------------------------------------------------------------------------------

    /** @return Collection<int, EmailLabel> */
    #[Computed]
    public function labels(): Collection
    {
        $this->company();

        return EmailLabel::query()->where('company_id', $this->companyId)->withCount('threads')->orderBy('name')->get();
    }

    public function saveLabel(): void
    {
        $this->company();
        $this->labelName = trim((string) preg_replace('/\s+/u', ' ', $this->labelName));

        $this->validate([
            'labelName' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, \Closure $fail): void {
                if (EmailLabel::query()->where('company_id', $this->companyId)->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                    ->when($this->editingLabelId, fn ($query) => $query->whereKeyNot($this->editingLabelId))->exists()) {
                    $fail(__('There is already a label with that name.'));
                }
            }],
            'labelColor' => ['required', Rule::in(EmailLabel::COLORS)],
        ], [], ['labelName' => __('Label name')]);

        if ($this->editingLabelId !== null) {
            EmailLabel::query()->where('company_id', $this->companyId)->whereKey($this->editingLabelId)->update(['name' => $this->labelName, 'color' => $this->labelColor]);
        } else {
            EmailLabel::query()->create(['company_id' => $this->companyId, 'name' => $this->labelName, 'color' => $this->labelColor]);
        }

        $this->cancelLabel();
        unset($this->labels);
    }

    public function editLabel(int $labelId): void
    {
        $this->company();
        $label = EmailLabel::query()->where('company_id', $this->companyId)->find($labelId);

        if ($label !== null) {
            $this->editingLabelId = $label->getKey();
            $this->labelName = $label->name;
            $this->labelColor = $label->color;
            $this->resetErrorBag();
        }
    }

    public function cancelLabel(): void
    {
        $this->editingLabelId = null;
        $this->labelName = '';
        $this->labelColor = 'blue';
        $this->resetErrorBag();
    }

    /** Deletes the label, and takes it off its conversations; the mail itself is untouched. */
    public function deleteLabel(int $labelId): void
    {
        $this->company();
        $label = EmailLabel::query()->where('company_id', $this->companyId)->find($labelId);

        if ($label !== null) {
            $label->threads()->detach();
            $label->delete();
            unset($this->labels);
        }
    }

    // --- Helpers ----------------------------------------------------------------------------------------

    /** The current company, after re-checking who is asking (every handler starts here). */
    protected function company(): Company
    {
        $company = app(CompanyContext::class)->company();

        abort_unless($company !== null, 404, 'Select a company before opening Email inbox settings.');

        if ($this->companyId !== null) {
            abort_unless((int) $company->getKey() === $this->companyId, 409, 'The selected company changed. Reload Email inbox settings before continuing.');
        }

        $user = Auth::user();
        abort_unless($user?->canManageSettings() && $user->canAccessCompany((int) $company->getKey()), 403);

        return $company;
    }

    /** A rule: no other mailbox of this company has the address (whatever its case; addresses are kept in lower case). */
    protected function addressIsFree(bool $editing = false): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($editing): void {
            $taken = EmailMailbox::query()
                ->where('company_id', $this->companyId)
                ->whereRaw('LOWER(address) = ?', [mb_strtolower(trim((string) $value))])
                ->when($editing && $this->mailbox() !== null, fn ($query) => $query->whereKeyNot($this->mailbox()->getKey()))
                ->exists();

            if ($taken) {
                $fail(__('This company already has a mailbox with that address.'));
            }
        };
    }

    /** @return array<int, string> */
    protected function siteOptions(): array
    {
        return StorefrontSetting::withoutGlobalScopes()->where('company_id', $this->companyId)->orderBy('site_type')->orderBy('id')->get()
            ->mapWithKeys(fn (StorefrontSetting $row): array => [$row->getKey() => $row->siteTypeLabel().' · '.($row->siteDomain() ?: '—')])->all();
    }

    /** Only one of this company's sites; anything else means "the main site". */
    protected function ownSiteId(mixed $id): ?int
    {
        return filled($id) && StorefrontSetting::withoutGlobalScopes()->where('company_id', $this->companyId)->whereKey((int) $id)->exists() ? (int) $id : null;
    }

    protected function sendingSite(EmailMailbox $mailbox): ?StorefrontSetting
    {
        return $mailbox->storefront_setting_id
            ? StorefrontSetting::withoutGlobalScopes()->where('company_id', $this->companyId)->find($mailbox->storefront_setting_id)
            : StorefrontSetting::primaryFor($this->companyId);
    }

    /** The Worker script of docs/email-inbox/, to copy into Cloudflare. */
    public function workerScript(): string
    {
        $path = base_path('docs/email-inbox/cloudflare-email-worker.js');

        return is_file($path) ? (string) file_get_contents($path) : '';
    }
}
