<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AiUsageOverview;
use App\Models\AiUsageLog;
use App\Services\Ai\AiBudget;
use App\Services\Ai\AiUsage as AiUsageRecorder;
use App\Services\CompanyContext;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every call the company's AI tools made (App\Services\Ai\AiUsage writes them), this month's estimated cost and the
 * monthly budget (App\Services\Ai\AiBudget). Read-only; only a Super Admin changes the budget.
 */
class AiUsage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $slug = 'ai-usage';

    protected string $view = 'filament.pages.ai-usage';

    public static function getNavigationLabel(): string
    {
        return __('AI usage');
    }

    public function getTitle(): string
    {
        return __('AI usage');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('AI usage'),
            __('Every call to an AI service: what it was for, the model, whether it worked and what it probably cost. Text costs use the token prices of each tool on Integrations, or the default prices here; images and videos use the estimated cost of each provider profile. These are estimates, not the provider\'s bill. Rows are kept for 13 months.'),
        );
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->canAccessReports() ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function getHeaderWidgets(): array
    {
        return [AiUsageOverview::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('budget')
                ->label(__('Budget and prices'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->visible(fn (): bool => (auth()->user()?->isSuperAdmin() ?? false) && app(CompanyContext::class)->company() !== null)
                ->modalHeading(__('Monthly AI budget'))
                ->fillForm(fn (): array => app(AiBudget::class)->settings(app(CompanyContext::class)->company()))
                ->schema([
                    TextInput::make('monthly_budget_usd')
                        ->label(__('Monthly budget (USD)'))
                        ->numeric()->minValue(0)->step('0.01')->required()->live(onBlur: true)
                        ->infoTip(__('For this company\'s whole month of AI use. 0 means no budget. Super Admins are told when 80% and 100% of it is used.')),
                    Toggle::make('block_over_budget')
                        ->label(__('Stop AI calls when the budget is used up'))
                        ->infoTip(__('Off: the budget only warns. On: after it is used up no AI call is made until the next month — auto replies hand the chat to staff, and tools say why.'))
                        ->visible(fn (Get $get): bool => (float) $get('monthly_budget_usd') > 0),
                    TextInput::make('input_cost_per_million')
                        ->label(__('Price per 1M input tokens (USD)'))
                        ->numeric()->minValue(0)->step('0.0001')
                        ->required(fn (Get $get): bool => (float) $get('monthly_budget_usd') > 0)
                        ->infoTip(__('Used for tools with no prices of their own (translation, prompt enhancer, expense scan and others). Copy it from your AI provider\'s price list.')),
                    TextInput::make('output_cost_per_million')
                        ->label(__('Price per 1M output tokens (USD)'))
                        ->numeric()->minValue(0)->step('0.0001')
                        ->required(fn (Get $get): bool => (float) $get('monthly_budget_usd') > 0),
                ])
                ->action(function (array $data): void {
                    abort_unless(auth()->user()?->isSuperAdmin() ?? false, 403);

                    $company = app(CompanyContext::class)->company();
                    abort_if($company === null, 403);

                    app(AiBudget::class)->save($company, $data);
                    Notification::make()->title(__('AI budget saved'))->success()->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AiUsageLog::query()->with('user'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('Time'))->dateTime()->sortable(),
                TextColumn::make('feature')->label(__('Tool'))->badge()->color('gray')
                    ->formatStateUsing(fn (string $state): string => __(AiUsageRecorder::FEATURES[$state] ?? $state)),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state): string => __(AiUsageRecorder::STATUSES[$state] ?? $state))
                    ->color(fn (string $state): string => match ($state) {
                        AiUsageRecorder::OK => 'success',
                        AiUsageRecorder::BLOCKED => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('cost_usd')->label(__('Cost (USD)'))->numeric(decimalPlaces: 4)->placeholder('—')
                    ->summarize(Sum::make()->label(__('Total'))->numeric(decimalPlaces: 4)),
                TextColumn::make('model')->label(__('Model'))->placeholder('—')->searchable()->visibleFrom('lg'),
                TextColumn::make('error')->label(__('Problem'))->wrap()->limit(160)->placeholder('—')->visibleFrom('md'),
                TextColumn::make('user.name')->label(__('By'))->placeholder('—')->visibleFrom('xl'),
                TextColumn::make('input_tokens')->label(__('Input tokens'))->numeric()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('output_tokens')->label(__('Output tokens'))->numeric()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('units')->label(__('Pictures or videos'))->numeric()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('duration_ms')->label(__('Duration (ms)'))->numeric()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('provider')->label(__('Provider'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->groups([
                Group::make('feature')->label(__('Tool'))
                    ->getTitleFromRecordUsing(fn (AiUsageLog $record): string => __(AiUsageRecorder::FEATURES[$record->feature] ?? $record->feature)),
            ])
            ->filters([
                Filter::make('this_month')
                    ->label(__('This month only'))
                    ->toggle()
                    ->default()
                    ->query(fn (Builder $query): Builder => $query->where('created_at', '>=', app(AiBudget::class)->monthStart())),
                SelectFilter::make('feature')->label(__('Tool'))
                    ->options(collect(AiUsageRecorder::FEATURES)->map(fn (string $label): string => __($label))->all()),
                SelectFilter::make('status')->label(__('Status'))
                    ->options(collect(AiUsageRecorder::STATUSES)->map(fn (string $label): string => __($label))->all()),
            ])
            ->emptyStateHeading(__('No AI calls yet'));
    }
}
