<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Courier;
use App\Models\CourierProvider;
use App\Services\CourierHandoverSheetService;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * Parcels booked through one courier on one day, with the cash to collect
 * (16_AI_INBOX_CONTROL_PLANE_PLAN.md §4.8). The print view is a separate
 * page so the rider gets a clean sheet.
 */
class CourierHandoverSheet extends Page
{
    protected static ?string $cluster = Courier::class;

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected string $view = 'filament.pages.courier-handover-sheet';

    public ?int $providerId = null;

    public string $date = '';

    public static function getNavigationLabel(): string
    {
        return __('Handover sheet');
    }

    public function getTitle(): string
    {
        return __('Courier handover sheet');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('sales.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->date = LocalTime::today();
        $this->providerId = $this->providers()->first()?->getKey();
    }

    /** @return Collection<int, CourierProvider> */
    public function providers()
    {
        return CourierProvider::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get();
    }

    /** @return array<string, mixed>|null */
    public function sheet(): ?array
    {
        $provider = $this->providerId ? CourierProvider::query()->find($this->providerId) : null;

        return $provider ? app(CourierHandoverSheetService::class)->build($provider, $this->date ?: null) : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 2, 'lg' => 4])->schema([
                Select::make('providerId')
                    ->label(__('Courier'))
                    ->options(fn (): array => $this->providers()->pluck('name', 'id')->all())
                    ->selectablePlaceholder(false)
                    ->live(),
                DatePicker::make('date')
                    ->label(__('Day'))
                    ->closeOnDateSelection()
                    ->live(),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label(__('Print sheet'))
                ->icon(Heroicon::OutlinedPrinter)
                ->url(fn (): ?string => $this->printUrl(), shouldOpenInNewTab: true)
                ->visible(fn (): bool => $this->printUrl() !== null),
        ];
    }

    public function printUrl(): ?string
    {
        // The date picker keeps a time with the day; the print page takes the day alone.
        return $this->providerId
            ? route('courier.handover-sheet', ['provider' => $this->providerId, 'date' => $this->date ? substr($this->date, 0, 10) : null, 'print' => 1])
            : null;
    }
}
