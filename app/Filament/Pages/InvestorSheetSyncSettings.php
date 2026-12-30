<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Investments;
use App\Models\Company;
use App\Models\Investment;
use App\Models\InvestorGroup;
use App\Models\InvestorSheetRow;
use App\Models\InvestorSheetSync;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\Investment\InvestorSheetSyncService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Google Sheet sync for investors (owner request 2026-12-30): connect the
 * company's investor sheet once, and new and corrected rows come into the
 * ERP on their own (every 10 minutes, or "Sync now").
 */
class InvestorSheetSyncSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?string $cluster = Investments::class;

    protected static ?int $navigationSort = 91;

    protected string $view = 'filament.pages.investor-sheet-sync-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Google Sheet sync');
    }

    public function getTitle(): string
    {
        return __('Google Sheet sync');
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('investments.manage') ?? false;
    }

    public function company(): ?Company
    {
        $context = app(CompanyContext::class);

        return $context->isAllCompanies() ? null : $context->company();
    }

    public function sync(): ?InvestorSheetSync
    {
        return $this->company() ? InvestorSheetSync::query()->first() : null;
    }

    public function mount(): void
    {
        $sync = $this->sync();

        $this->form->fill([
            'enabled' => (bool) $sync?->enabled,
            'spreadsheet' => $sync?->spreadsheet_id ? 'https://docs.google.com/spreadsheets/d/'.$sync->spreadsheet_id : null,
            'service_account_json' => null,
            'payment_method' => $sync?->payment_method ?? 'bank',
            'tabs' => (array) ($sync?->tabs ?? []),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncNow')
                ->label(__('Sync now'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => (bool) $this->sync()?->isReady())
                ->action(fn () => $this->syncNow()),
            Action::make('testConnection')
                ->label(__('Test connection'))
                ->icon(Heroicon::OutlinedSignal)
                ->color('gray')
                ->visible(fn (): bool => (bool) $this->sync()?->isReady())
                ->action(fn () => $this->testConnection()),
            Action::make('saveChanges')
                ->label(__('Save changes'))
                ->icon(Heroicon::OutlinedCheck)
                ->action(fn () => $this->save())
                ->keyBindings(['mod+s'])
                ->visible(fn (): bool => $this->company() !== null),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Connect the investor sheet'))
                    ->icon('heroicon-o-table-cells')
                    ->infoTip(__('The sheet stays private: it is shared only with the service account below. New rows become investors at once, a corrected row corrects the investor in the ERP, and a row with a group and an amount becomes the group deposit. Money already booked is never changed from the sheet, and nothing is ever deleted because a row is gone. The ERP never writes to the sheet.'))
                    ->schema([
                        Toggle::make('enabled')
                            ->label(__('Sync this sheet every 10 minutes')),
                        TextInput::make('spreadsheet')
                            ->label(__('Sheet link'))
                            ->placeholder('https://docs.google.com/spreadsheets/d/…')
                            ->infoTip(__('Open the sheet in Google Sheets and copy the address from the browser.'))
                            ->maxLength(500),
                        Textarea::make('service_account_json')
                            ->label(__('Service account key (JSON)'))
                            ->rows(4)
                            ->placeholder(fn (): string => $this->sync()?->serviceAccountEmail() ? __('Saved. Paste a new key only to replace it.') : '{"type": "service_account", …}')
                            ->infoTip(__('In Google Cloud: make a project, turn on the Google Sheets API, make a service account, and download its key as JSON. Paste the whole file here. It is stored encrypted and never shown again.'))
                            ->columnSpanFull(),
                        Text::make(fn (): HtmlString|string => $this->shareWith())->columnSpanFull(),
                        Select::make('payment_method')
                            ->label(__('Payment method of deposits from the sheet'))
                            ->options(collect(Investment::PAYMENT_METHODS)->map(fn (string $label): string => __($label))->all())
                            ->required(),
                    ])->columns(['default' => 1, 'md' => 2]),
                Section::make(__('Tabs to read'))
                    ->icon('heroicon-o-rectangle-stack')
                    ->infoTip(__('Leave empty to read every tab that has a name or phone column. Name a tab and pick a group when the whole tab is one group; a Group column in a row (for example G1) is used first.'))
                    ->schema([
                        Repeater::make('tabs')
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('tab')->label(__('Tab name'))->required()->maxLength(100),
                                Select::make('group_id')
                                    ->label(__('Group of this tab'))
                                    ->options(fn (): array => InvestorGroup::query()->orderBy('group_code')->get()->mapWithKeys(fn (InvestorGroup $group): array => [$group->getKey() => trim($group->group_code.' — '.$group->name, ' —')])->all())
                                    ->placeholder(__('From the Group column')),
                            ])
                            ->columns(2)
                            ->addActionLabel(__('Add a tab'))
                            ->defaultItems(0),
                    ]),
                Section::make(__('Last sync'))
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Text::make(fn (): HtmlString|string => $this->lastSync())->columnSpanFull(),
                    ])
                    ->visible(fn (): bool => $this->sync() !== null),
                Section::make(__('Rows that need attention'))
                    ->icon('heroicon-o-exclamation-triangle')
                    ->infoTip(__('Fix these in the sheet (or in the ERP for money already booked). A row is tried again on every sync until it is right.'))
                    ->schema([
                        Text::make(fn (): HtmlString|string => $this->issues())->columnSpanFull(),
                    ])
                    ->visible(fn (): bool => $this->sync()?->rows()->where('status', InvestorSheetRow::STATUS_ISSUE)->exists() ?? false),
            ]);
    }

    public function save(): void
    {
        $company = $this->company();

        if (! $company) {
            return;
        }

        $state = $this->form->getState();
        $spreadsheet = InvestorSheetSync::spreadsheetIdFrom($state['spreadsheet'] ?? null);

        if (filled($state['spreadsheet'] ?? null) && $spreadsheet === null) {
            throw ValidationException::withMessages(['data.spreadsheet' => __('This is not a Google Sheets link.')]);
        }

        $sync = $this->sync() ?? new InvestorSheetSync(['company_id' => $company->getKey()]);
        $key = trim((string) ($state['service_account_json'] ?? ''));

        if ($key !== '') {
            $decoded = json_decode($key, true);

            if (! is_array($decoded) || ($decoded['type'] ?? null) !== 'service_account' || blank($decoded['client_email'] ?? null) || blank($decoded['private_key'] ?? null)) {
                throw ValidationException::withMessages(['data.service_account_json' => __('The service account key is not valid. Paste the whole JSON file Google gave for the service account.')]);
            }

            $sync->service_account_json = $key;
        }

        $sync->fill([
            'enabled' => (bool) ($state['enabled'] ?? false),
            'spreadsheet_id' => $spreadsheet,
            'payment_method' => $state['payment_method'] ?? 'bank',
            'tabs' => array_values(array_map(fn (array $tab): array => ['tab' => trim((string) $tab['tab']), 'group_id' => filled($tab['group_id'] ?? null) ? (int) $tab['group_id'] : null], (array) ($state['tabs'] ?? []))),
        ]);

        if ($sync->enabled && ! $sync->isReady()) {
            throw ValidationException::withMessages(['data.enabled' => __('Add the sheet link and the service account key first.')]);
        }

        // The sync's deposits and approved bank accounts are recorded under the person who set it up.
        $sync->run_as_user_id = Auth::id();
        $sync->save();

        app(AuditLogService::class)->record('investor_sheet.settings_saved', $sync, null, ['enabled' => $sync->enabled, 'spreadsheet_id' => $sync->spreadsheet_id, 'key_replaced' => $key !== '']);
        $this->form->fill([...$state, 'service_account_json' => null]);

        Notification::make()->title(__('Google Sheet sync saved'))->success()->send();
    }

    public function testConnection(): void
    {
        try {
            $tabs = app(InvestorSheetSyncService::class)->testConnection($this->sync());
        } catch (Throwable $exception) {
            Notification::make()->title(__('The sheet could not be read'))->body($this->messageOf($exception))->danger()->send();

            return;
        }

        Notification::make()->title(__('Connected'))->body(__('Tabs found: :tabs', ['tabs' => implode(', ', $tabs)]))->success()->send();
    }

    public function syncNow(): void
    {
        $user = Auth::user();

        try {
            $summary = app(InvestorSheetSyncService::class)->run($this->sync(), $user instanceof User ? $user : null);
        } catch (Throwable $exception) {
            Notification::make()->title(__('The sheet could not be read'))->body($this->messageOf($exception))->danger()->send();

            return;
        }

        Notification::make()
            ->title(__('Sheet synced'))
            ->body(__(':rows rows read: :created new, :updated corrected, :deposits deposits added, :issues need attention.', $summary))
            ->{$summary['issues'] > 0 ? 'warning' : 'success'}()
            ->send();
    }

    private function messageOf(Throwable $exception): string
    {
        return $exception instanceof ValidationException
            ? (string) collect($exception->errors())->flatten()->first()
            : $exception->getMessage();
    }

    private function shareWith(): HtmlString|string
    {
        $email = $this->sync()?->serviceAccountEmail();

        if (! $email) {
            return '';
        }

        return new HtmlString(e(__('Share the sheet with this e-mail (Viewer is enough):')).' <b>'.e($email).'</b>');
    }

    private function lastSync(): HtmlString|string
    {
        $sync = $this->sync();

        if (! $sync?->last_synced_at) {
            return __('Not synced yet.');
        }

        $when = e($sync->last_synced_at->timezone(config('app.timezone'))->format('d M Y, h:i A'));

        if ($sync->last_status === InvestorSheetSync::STATUS_FAILED) {
            return new HtmlString(e(__('Last try :when failed:', ['when' => $sync->last_synced_at->timezone(config('app.timezone'))->format('d M Y, h:i A')])).' <b>'.e((string) $sync->last_error).'</b>');
        }

        $summary = (array) $sync->last_summary + ['rows' => 0, 'created' => 0, 'updated' => 0, 'deposits' => 0, 'issues' => 0];

        return new HtmlString($when.' — '.e(__(':rows rows read: :created new, :updated corrected, :deposits deposits added, :issues need attention.', $summary)));
    }

    private function issues(): HtmlString|string
    {
        $rows = $this->sync()?->rows()->where('status', InvestorSheetRow::STATUS_ISSUE)->with('investor:id,name')->orderBy('tab')->orderBy('row_number')->limit(200)->get() ?? collect();

        if ($rows->isEmpty()) {
            return '';
        }

        $items = $rows->map(function (InvestorSheetRow $row): string {
            $where = e(__(':tab, row :row', ['tab' => $row->tab, 'row' => $row->row_number ?? '—']));
            $who = $row->investor ? ' — '.e($row->investor->name) : '';
            $messages = collect((array) $row->messages)
                ->map(fn (array $message): string => e(__((string) ($message['message'] ?? ''), (array) ($message['params'] ?? []))))
                ->implode('<br>');

            return '<li style="margin-bottom:.5rem"><b>'.$where.$who.'</b><br>'.$messages.'</li>';
        })->implode('');

        return new HtmlString('<ul>'.$items.'</ul>');
    }
}
