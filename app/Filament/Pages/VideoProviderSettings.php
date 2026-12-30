<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Settings;
use App\Filament\Pages\Concerns\OpenedFromIntegrations;
use App\Filament\Support\AiTestAction;
use App\Filament\Support\ModelEndCallout;
use App\Services\Ai\AiConnectionCheck;
use App\Services\CompanyContext;
use App\Services\VideoGeneration\Providers\GoogleVideoProvider;
use App\Services\VideoGeneration\VideoDriveExporter;
use App\Services\VideoGeneration\VideoProviderSettingsService;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * 12_AI_TOOL_MENU_VIDEO_GENERATION_PLAN.md §6.1 / §7.3 — where a super admin
 * registers the video providers the Video Generation tool can use. Each
 * profile has its own **encrypted-per-company** API key; staff pick one at
 * generation time. Line-for-line mirror of ImageProviderSettings — its own
 * page, opened from the "AI tool providers" cards on Settings → Integrations.
 * VideoProviderSettingsService is the only thing that touches the underlying
 * `companies.settings->ai_tools->video_generation` list.
 *
 * Also holds the company's Google Drive folder for "Save to Google Drive"
 * (Phase 4, VideoDriveExporter). The Google service account itself is the one
 * on Settings → Backups; this page only picks the folder.
 */
class VideoProviderSettings extends Page
{
    use OpenedFromIntegrations;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $cluster = Settings::class;

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Video Providers';

    protected static ?string $title = 'Video Providers';

    protected string $view = 'filament.pages.video-provider-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public function hasSelectedCompany(): bool
    {
        $context = app(CompanyContext::class);

        return $context->hasCompany() && ! $context->isAllCompanies();
    }

    public function mount(): void
    {
        if (! $this->hasSelectedCompany()) {
            $this->form->fill(['video_provider_profiles' => [], 'drive_folder_id' => null]);

            return;
        }

        $company = app(CompanyContext::class)->company();

        $this->form->fill([
            'video_provider_profiles' => app(VideoProviderSettingsService::class)->list($company),
            'drive_folder_id' => app(VideoDriveExporter::class)->folderId($company),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Repeater::make('video_provider_profiles')
                    ->label(__('Video providers'))
                    ->addActionLabel(__('Add video provider'))
                    ->reorderable(false)
                    ->collapsible()
                    ->collapsed()
                    ->defaultItems(0)
                    ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                    ->schema($this->providerFields())
                    ->columnSpanFull(),
                Section::make(__('Save to Google Drive'))
                    ->infoTip(__('Lets staff send a copy of a finished video to a Google Drive folder. The storefront keeps playing the video from this app’s own storage.'))
                    ->schema([
                        TextInput::make('drive_folder_id')
                            ->label(__('Google Drive folder ID or link'))
                            ->maxLength(500)
                            ->placeholder(__('https://drive.google.com/drive/folders/…'))
                            ->infoTip(fn (): string => $this->driveHelperText()),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    protected function driveHelperText(): string
    {
        $email = app(VideoDriveExporter::class)->serviceAccountEmail();

        if (blank($email)) {
            return __('First add a Google service account on Settings → Backups → Google Drive Backup. This uses the same account.');
        }

        return __('Share the folder with :email as an Editor. Use a folder in a Shared Drive: Google may refuse uploads into a normal My Drive folder with “Service Accounts do not have storage quota”. Leave blank to hide the button.', ['email' => $email]);
    }

    /**
     * One row of the provider list. `id` and `has_api_key` are Hidden so they
     * survive the repeater's dehydrate — the service matches an existing
     * profile by `id` to keep its stored (encrypted) key when the key field
     * is left blank.
     *
     * @return array<int, Field>
     */
    protected function providerFields(): array
    {
        return [
            Hidden::make('id'),
            Hidden::make('has_api_key'),
            TextInput::make('label')
                ->label(__('Display name'))
                ->required()
                ->maxLength(100)
                ->placeholder(__('e.g. Google Gemini — product video')),
            Select::make('api_format')
                ->label(__('Provider type'))
                // A switched-off service stays listed only for a profile that already uses it.
                ->options(fn (Get $get): array => array_filter(
                    Lang::map(VideoProviderSettingsService::API_FORMATS),
                    fn (string $format): bool => ! VideoProviderSettingsService::isRetired($format) || $get('api_format') === $format,
                    ARRAY_FILTER_USE_KEY,
                ))
                ->default('google')
                ->required()
                ->native(false)
                ->live(),
            Callout::make(__('This service has been switched off'))
                ->description(fn (Get $get): ?string => VideoProviderSettingsService::isRetired($get('api_format'))
                    ? VideoProviderSettingsService::retiredMessage($get('api_format'))
                    : null)
                ->status('danger')
                ->visible(fn (Get $get): bool => VideoProviderSettingsService::isRetired($get('api_format')))
                ->columnSpanFull(),
            TextInput::make('model')
                ->label(__('Model'))
                ->maxLength(120)
                ->live(onBlur: true)
                ->placeholder(fn (Get $get): ?string => $get('api_format') === 'google' ? GoogleVideoProvider::DEFAULT_MODEL : null)
                ->infoTip(fn (Get $get): string => $get('api_format') === 'google'
                    ? __('Leave blank to use :model.', ['model' => GoogleVideoProvider::DEFAULT_MODEL])
                    : __('Optional. Forwarded to the endpoint if it accepts one.'))
                ->visible(fn (Get $get): bool => ! VideoProviderSettingsService::isRetired($get('api_format'))),
            ModelEndCallout::for('model', fn (Get $get): bool => ! VideoProviderSettingsService::isRetired($get('api_format'))),
            TextInput::make('cost_per_video')
                ->label(__('Approx. cost per video'))
                ->numeric()
                ->minValue(0)
                ->step('0.0001')
                ->default(0)
                ->infoTip(__('Optional. Used only to estimate spend on the Video Governance usage dashboard (Marketing → AI videos → Video Governance) — not billed.')),
            TextInput::make('base_url')
                ->label(fn (Get $get): string => $get('api_format') === 'custom' ? __('Submit URL (required)') : __('Base URL (optional)'))
                ->url()
                ->maxLength(500)
                ->required(fn (Get $get): bool => $get('api_format') === 'custom')
                ->placeholder(__('Leave blank for the provider\'s default endpoint'))
                ->columnSpanFull(),
            TextInput::make('poll_url_template')
                ->label(__('Poll URL template'))
                ->maxLength(500)
                ->required(fn (Get $get): bool => $get('api_format') === 'custom')
                ->visible(fn (Get $get): bool => $get('api_format') === 'custom')
                ->placeholder(__('https://your-host/jobs/{job_id}'))
                ->infoTip(__('The status-check URL for a submitted job. {job_id} is replaced with the provider\'s own job id.'))
                ->columnSpanFull(),
            TextInput::make('api_key')
                ->label(__('API key'))
                ->password()
                ->revealable()
                ->maxLength(500)
                ->hintAction(AiTestAction::make('testProvider', fn (Get $get): array => $this->testProvider($get), __('Test (free)')))
                ->placeholder(fn (Get $get): string => $get('has_api_key') ? '••••••••' : 'sk-...')
                ->infoTip(fn (Get $get): string => $get('has_api_key')
                    ? __('Saved and encrypted — leave blank to keep it.')
                    : __('Stored encrypted per company.')),
            Toggle::make('is_default')
                ->label(__('Use as this company\'s default provider'))
                ->columnSpanFull(),
        ];
    }

    /** Asks the provider about the model and key as typed. Makes nothing and costs nothing. */
    protected function testProvider(Get $get): array
    {
        abort_unless(static::canAccess(), 403);

        $saved = collect(app(VideoProviderSettingsService::class)->all(app(CompanyContext::class)->company()))->firstWhere('id', $get('id')) ?? [];

        return app(AiConnectionCheck::class)->media([
            'api_format' => (string) $get('api_format'),
            'model' => trim((string) $get('model')),
            'base_url' => trim((string) $get('base_url')),
            'api_key' => AiTestAction::key($get('api_key'), $saved['api_key'] ?? null, $get('base_url'), $saved['base_url'] ?? null),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label(__('Save changes'))
                ->icon(Heroicon::OutlinedCheck)
                ->keyBindings(['mod+s'])
                ->visible(fn (): bool => $this->hasSelectedCompany())
                ->action('save'),
        ];
    }

    public function save(): void
    {
        if (! $this->hasSelectedCompany()) {
            Notification::make()->title(__('Select a single company first'))->warning()->send();

            return;
        }

        $state = $this->form->getState();
        $company = app(CompanyContext::class)->company();

        app(VideoProviderSettingsService::class)->save(
            $company,
            is_array($state['video_provider_profiles'] ?? null) ? $state['video_provider_profiles'] : [],
        );

        app(VideoDriveExporter::class)->saveFolderId($company->refresh(), $state['drive_folder_id'] ?? null);

        $this->mount();

        Notification::make()->title(__('Video providers saved'))->success()->send();
    }
}
