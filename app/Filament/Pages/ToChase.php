<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Crm;
use App\Services\Crm\ToChaseService;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Resources\Concerns\HasTabs;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/**
 * People who wanted to buy and did not (16_AI_INBOX_CONTROL_PLANE_PLAN.md
 * §4.8): carts left behind, checkouts stopped at the payment, leads with no
 * order. Worked out each time from the data; only "contacted" is stored.
 */
class ToChase extends Page implements HasTable
{
    use HasTabs;
    use InteractsWithTable;

    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    protected static ?string $cluster = Crm::class;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoneArrowUpRight;

    /** @var array<int, array<string, Collection<string, array<string, mixed>>>> the lists, by days looked back */
    private array $views = [];

    public static function getNavigationLabel(): string
    {
        return __('To chase');
    }

    public function getTitle(): string
    {
        return __('To chase');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('To chase'),
            __('Anyone who ordered after their last sign of interest is left out. Someone you marked as contacted comes back only if they show interest again.'),
        );
    }

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-chase-page'];
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('crm.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->loadDefaultActiveTab();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    public function canManage(): bool
    {
        return auth()->user()?->hasPermission('crm.manage') ?? false;
    }

    /** Everyone to chase, then each place they stopped, then the people already contacted. */
    public function getTabs(): array
    {
        $labels = [
            'all' => __('All'),
            'cart' => __('Cart'),
            'checkout' => __('Checkout'),
            'lead' => __('Lead'),
            'contacted' => __('Contacted'),
        ];

        return collect($labels)->map(fn (string $label, string $view): Tab => Tab::make($label)
            // Asked for when the tabs are drawn, not when they are made, so a filter removed in this request counts.
            ->badge(fn (): ?string => ($count = $this->views()[$view]->count()) > 0 ? BanglaDigits::number($count) : null)
            ->badgeColor($view === 'all' ? 'warning' : 'gray'))
            ->all();
    }

    /** The open tab; anything else in the address bar is the whole list. */
    public function openView(): string
    {
        return in_array($this->activeTab, ['cart', 'checkout', 'lead', 'contacted'], true) ? $this->activeTab : 'all';
    }

    /** Where someone stopped is written only on a tab that mixes places. */
    public function showsSources(): bool
    {
        return in_array($this->openView(), ['all', 'contacted'], true);
    }

    /** @return array<string, Collection<string, array<string, mixed>>> */
    protected function views(): array
    {
        $days = (int) ($this->tableFilters['days']['value'] ?? 0);
        $days = in_array($days, ToChaseService::DAY_CHOICES, true) ? $days : ToChaseService::DAY_CHOICES[0];

        return $this->views[$days] ??= app(ToChaseService::class)->views($days);
    }

    public static function isContacted(array $record): bool
    {
        return $record['contacted_at'] !== null && $record['contacted_at']->greaterThanOrEqualTo($record['last_at']);
    }

    public static function sourceLabel(string $source): string
    {
        return __(ToChaseService::SOURCES[$source] ?? $source);
    }

    public static function sourceColor(string $source): string
    {
        return match ($source) {
            'cart' => 'warning',
            'checkout' => 'info',
            default => 'gray',
        };
    }

    public function markContacted(string $phone): void
    {
        abort_unless($this->canManage(), 403);
        app(ToChaseService::class)->markContacted($phone, auth()->user());
        $this->forgetRows();
        Notification::make()->title(__('Marked as contacted.'))->success()->send();
    }

    public function undoContacted(string $phone): void
    {
        abort_unless($this->canManage(), 403);
        app(ToChaseService::class)->unmarkContacted($phone);
        $this->forgetRows();
    }

    /** The lists and their counts are read again after a change. */
    private function forgetRows(): void
    {
        $this->views = [];
        $this->flushCachedTableRecords();
    }

    public function table(Table $table): Table
    {
        $days = fn (int $count): string => __(':days days', ['days' => BanglaDigits::number($count)]);
        [$first, $second, $third] = ToChaseService::DAY_CHOICES;

        return $table
            ->records(function (?string $search, int|string $page, int|string $recordsPerPage): LengthAwarePaginator {
                $rows = $this->views()[$this->openView()];

                if (filled($search)) {
                    $term = Str::lower(BanglaDigits::toLatin(trim($search)));
                    $rows = $rows->filter(fn (array $row): bool => Str::contains(Str::lower($row['name'].' '.$row['phone']), $term));
                }

                $perPage = $recordsPerPage === 'all' ? max($rows->count(), 1) : (int) $recordsPerPage;

                return new LengthAwarePaginator($rows->forPage((int) $page, $perPage), $rows->count(), $perPage, (int) $page);
            })
            ->searchable()
            ->columns([
                TextColumn::make('name')->label(__('Customer'))
                    ->state(fn (array $record): string => $record['name'] ?: __('No name'))
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (array $record): string => $record['phone']),

                TextColumn::make('sources')->label(__('Where they stopped'))
                    ->state(fn (array $record): array => $record['sources'])
                    ->formatStateUsing(fn (string $state): string => self::sourceLabel($state))
                    ->badge()
                    ->color(fn (string $state): string => self::sourceColor($state))
                    ->visible(fn (): bool => $this->showsSources()),

                TextColumn::make('detail')->label(__('What they wanted'))
                    ->placeholder('—')
                    ->wrap(),

                TextColumn::make('last_at')->label(__('When'))
                    ->state(fn (array $record): string => LocalTime::todayOrDateTime($record['last_at'])),

                TextColumn::make('contacted_at')->label(__('Contacted'))
                    ->state(fn (array $record): string => LocalTime::todayOrDateTime($record['contacted_at']))
                    ->visible(fn (): bool => $this->openView() === 'contacted'),

                ViewColumn::make('phone_card')
                    ->view('filament.to-chase.card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-chase-card-cell']),
            ])
            ->filters([
                // Empty means the shortest window, so the filter counts as "on" only when it is widened.
                SelectFilter::make('days')->label(__('Looking back'))
                    ->options([$second => $days($second), $third => $days($third)])
                    ->placeholder($days($first)),
            ])
            ->recordActions([
                Action::make('whatsapp')->label(__('WhatsApp'))->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->button()
                    ->color('gray')
                    ->url(fn (array $record): string => 'https://wa.me/'.$record['phone'], shouldOpenInNewTab: true),
                ActionGroup::make([
                    Action::make('call')->label(__('Call'))->icon(Heroicon::OutlinedPhone)
                        ->url(fn (array $record): string => 'tel:+'.$record['phone']),
                    Action::make('contacted')->label(__('Mark contacted'))->icon(Heroicon::OutlinedCheck)
                        ->color('success')
                        ->visible(fn (array $record): bool => $this->canManage() && ! self::isContacted($record))
                        ->action(fn (array $record) => $this->markContacted($record['phone'])),
                    Action::make('undo')->label(__('Undo'))->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (array $record): bool => $this->canManage() && self::isContacted($record))
                        ->action(fn (array $record) => $this->undoContacted($record['phone'])),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading(fn (): string => $this->openView() === 'contacted'
                ? __('Nobody is marked as contacted.')
                : __('Nobody to chase right now.'));
    }
}
