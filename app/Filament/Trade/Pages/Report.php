<?php

namespace App\Filament\Trade\Pages;

use App\Services\TradeReportService;
use App\Support\ImsNumbers;
use App\Support\InfoTip;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * One report on screen (TradeReportService): the period to show (a day, a
 * month, from–to, or as of today) and the table — cards on a phone — with
 * PDF and Excel buttons for the same period. Needs "trade.reports".
 */
class Report extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'report';

    protected string $view = 'filament.trade.pages.report';

    #[Url]
    public string $type = 'daily_sales';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('trade.reports') ?? false;
    }

    public function mount(): void
    {
        abort_unless(array_key_exists($this->type, TradeReportService::REPORTS), 404);

        $defaults = app(TradeReportService::class)->defaults($this->type);
        $this->from = $this->from ?: $defaults['from'];
        $this->to = $this->to ?: $defaults['to'];
    }

    public function kind(): string
    {
        return app(TradeReportService::class)->kind($this->type);
    }

    public function getTitle(): string
    {
        return __(TradeReportService::REPORTS[$this->type][0] ?? 'Reports');
    }

    /**
     * The period: a day, a month, or from and to. Filament's pickers, so the
     * date reads in the app's local style and not the browser's.
     */
    public function periodForm(Schema $schema): Schema
    {
        $range = $this->kind() === 'range';

        return $schema
            ->columns($range ? ['default' => 2] : ['default' => 1])
            ->components(match ($this->kind()) {
                'day' => [DatePicker::make('from')->label(__('Date'))->hiddenLabel()->maxDate(now())->closeOnDateSelection()->live()],
                'month' => [Select::make('from')->label(__('Month'))->hiddenLabel()->options($this->monthOptions())->selectablePlaceholder(false)->live()],
                'range' => [
                    DatePicker::make('from')->label(__('From'))->closeOnDateSelection()->live(),
                    DatePicker::make('to')->label(__('To'))->closeOnDateSelection()->live(),
                ],
                default => [],
            });
    }

    /** @return array<string, string> the last ten years of months, newest first, keyed "2026-10" */
    protected function monthOptions(): array
    {
        $month = CarbonImmutable::now()->startOfMonth();

        return collect(range(0, 119))
            ->mapWithKeys(function (int $back) use ($month): array {
                $shown = $month->subMonths($back);

                return [$shown->format('Y-m') => ImsNumbers::digits($shown->translatedFormat('F Y'))];
            })
            ->all();
    }

    /** The picker's live value may carry a time ("2026-07-01 00:00:00"): the address keeps the date only. */
    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to'], true)) {
            $this->{$property} = substr((string) $this->{$property}, 0, 10);
        }
    }

    /** The title, with what the columns mean behind its ⓘ; live figures stay under the table. */
    public function getHeading(): string|Htmlable
    {
        $report = $this->report();
        $tips = array_diff($report['notes'], $report['figures']);

        return InfoTip::heading(TradeReportService::REPORTS[$this->type][0] ?? 'Reports', implode(' ', $tips));
    }

    /** @var array<string, array<string, mixed>> the report by period: the title and the table ask for the same one */
    protected array $built = [];

    /** @return array<string, mixed> */
    protected function report(): array
    {
        return $this->built[$this->fromDate().'|'.$this->to] ??= app(TradeReportService::class)->build($this->type, $this->fromDate(), $this->to);
    }

    /** The dates handed to the service: a month picker gives "2026-10". */
    protected function fromDate(): string
    {
        return (string) app(TradeReportService::class)->fromDate($this->type, $this->from);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $query = ['from' => $this->fromDate(), 'to' => $this->to];

        return [
            'report' => $this->report(),
            'kind' => $this->kind(),
            'printUrl' => route('filament.trade.reports.download', ['report' => $this->type, 'format' => 'print', ...$query]),
            'pdfUrl' => route('filament.trade.reports.download', ['report' => $this->type, 'format' => 'pdf', ...$query]),
            'excelUrl' => route('filament.trade.reports.download', ['report' => $this->type, 'format' => 'xlsx', ...$query]),
            'backUrl' => Reports::getUrl(panel: 'trade'),
        ];
    }
}
