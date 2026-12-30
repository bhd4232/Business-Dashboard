<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Ads;
use App\Jobs\GenerateAdRecommendationsJob;
use App\Models\MetaAdAccount;
use App\Models\MetaAdProposal;
use App\Services\CompanyContext;
use App\Services\MetaAdsAiAssistantService;
use App\Support\BanglaDigits;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * Phase D: lists AI-drafted campaign recommendations
 * (App\Services\MetaAdsAiAssistantService) for the selected ad account, and
 * lets the owner review/launch or dismiss each one. Generating never
 * spends money or touches Meta at all — the service only ever writes
 * MetaAdProposal rows with status "draft". "Review & Launch" hands off to
 * CreateMetaAdCampaign (Phase C), which always creates PAUSED objects on
 * Meta; only Phase B's explicit Resume ever starts real spending.
 */
class MetaAdsAiAssistant extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $cluster = Ads::class;

    protected static ?string $navigationLabel = 'AI Assistant';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'AI Marketing Assistant';

    protected string $view = 'filament.pages.meta-ads-ai-assistant';

    #[Url]
    public ?int $accountId = null;

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-meta-ai-page'];
    }

    public function getTitle(): string|\Illuminate\Contracts\Support\Htmlable
    {
        return __('AI Marketing Assistant');
    }

    public static function getNavigationLabel(): string
    {
        return __('AI Assistant');
    }

    public function mount(): void
    {
        if ($this->accountId === null) {
            $this->accountId = $this->accounts()->first()?->getKey();
        }
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('marketing.view') ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('accountId')
                ->label(__('Ad Account'))
                ->options(fn (): array => $this->accounts()->pluck('name', 'id')->all())
                ->native(false)
                ->live()
                ->maxWidth(Width::ExtraSmall)
                ->visible(fn (): bool => $this->accounts()->count() > 1)
                ->selectablePlaceholder(false)
                ->afterStateUpdated(fn () => $this->resetTable()),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')
                ->label(__('Generate Recommendations'))
                ->icon(Heroicon::OutlinedSparkles)
                ->visible(fn (): bool => Auth::user()?->hasPermission('marketing.create') ?? false)
                ->disabled(fn (): bool => $this->selectedAccount() === null || $this->isGenerating())
                ->action(function (MetaAdsAiAssistantService $service): void {
                    $account = $this->selectedAccount();

                    if (! $account) {
                        return;
                    }

                    if (($problem = $service->problem($account)) !== null) {
                        Notification::make()
                            ->title(__('Could not generate recommendations'))
                            ->body($problem)
                            ->danger()
                            ->send();

                        return;
                    }

                    $started = GenerateAdRecommendationsJob::start($account, Auth::id());

                    Notification::make()
                        ->title($started ? __('The AI is working on it') : __('Already working on it'))
                        ->body(__('You will get a notification when the recommendations are ready.'))
                        ->info()
                        ->send();

                    $this->resetTable();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('AI Recommendations'))
            ->query($this->currentQuery())
            ->poll(fn (): ?string => $this->isGenerating() ? '5s' : null)
            ->columns([
                TextColumn::make('product.name')->label(__('Product'))->searchable()->limit(40)->placeholder('-'),
                IconColumn::make('is_recommended')->label(__('Recommended'))->boolean(),
                TextColumn::make('suggested_budget')
                    ->label(__('Daily Budget'))
                    ->moneyWithoutTrailingZeroes(fn (MetaAdProposal $record): string => $record->account?->currency ?? 'USD'),
                TextColumn::make('suggested_duration_days')->label(__('Duration (days)'))->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? '-'))->placeholder('-'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        MetaAdProposal::STATUS_DRAFT => __('Draft'),
                        MetaAdProposal::STATUS_LAUNCHED => __('Launched'),
                        default => __(ucfirst($state)),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        MetaAdProposal::STATUS_DRAFT => 'warning',
                        MetaAdProposal::STATUS_LAUNCHED => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')->label(__('Generated'))->since()->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.meta-ads-ai-assistant.row-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->recordActions([
                Action::make('reviewAndLaunch')
                    ->label(__('Review & Launch'))
                    ->icon(Heroicon::OutlinedArrowRight)
                    ->button()
                    ->color('primary')
                    ->visible(fn (MetaAdProposal $record): bool => $record->status === MetaAdProposal::STATUS_DRAFT
                        && (Auth::user()?->hasPermission('marketing.create') ?? false))
                    ->url(fn (MetaAdProposal $record): string => CreateMetaAdCampaign::getUrl(['proposalId' => $record->getKey()])),
                ActionGroup::make([
                    Action::make('reasoning')
                        ->label(__('Reasoning'))
                        ->icon(Heroicon::OutlinedLightBulb)
                        ->color('gray')
                        ->modalHeading(__('AI Reasoning'))
                        ->modalWidth(Width::Large)
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel(__('Close'))
                        ->schema(fn (MetaAdProposal $record): array => [
                            TextEntry::make('reasoning')->label('')->state($record->reasoning_text ?: __('No reasoning recorded.')),
                        ]),
                    Action::make('dismiss')
                        ->label(__('Dismiss'))
                        ->icon(Heroicon::OutlinedXMark)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (MetaAdProposal $record): bool => $record->status === MetaAdProposal::STATUS_DRAFT
                            && (Auth::user()?->hasPermission('marketing.create') ?? false))
                        ->action(fn (MetaAdProposal $record) => $record->forceFill(['status' => MetaAdProposal::STATUS_DISMISSED])->save()),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading($this->selectedAccount() ? __('No recommendations yet') : __('No ad account selected'))
            ->emptyStateDescription($this->selectedAccount()
                ? ($this->selectedAccount()->aiGuardrailsConfigured()
                    ? __('Click Generate Recommendations to have the AI look at real stock/margin/sales data.')
                    : __('Set a Max Daily Budget under "AI Marketing Assistant Guardrails" on this ad account first.'))
                : __('Add and select a Meta Ads account to get started.'))
            ->emptyStateIcon(Heroicon::OutlinedSparkles);
    }

    /** @return Collection<int, MetaAdAccount> */
    public function accounts(): Collection
    {
        $companyId = app(CompanyContext::class)->id();

        return MetaAdAccount::query()
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function selectedAccount(): ?MetaAdAccount
    {
        if (! $this->accountId) {
            return null;
        }

        return $this->accounts()->firstWhere('id', $this->accountId);
    }

    /** A recommendation run for the chosen account is queued or running. */
    public function isGenerating(): bool
    {
        return $this->accountId !== null && GenerateAdRecommendationsJob::running($this->accountId);
    }

    protected function currentQuery(): Builder
    {
        if (! $this->accountId) {
            return MetaAdProposal::query()->whereRaw('1 = 0');
        }

        return MetaAdProposal::query()
            ->where('meta_ad_account_id', $this->accountId)
            ->whereIn('status', [MetaAdProposal::STATUS_DRAFT, MetaAdProposal::STATUS_LAUNCHED]);
    }
}
