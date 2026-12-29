<?php

namespace App\Filament\Investor\Pages;

use App\Filament\Investor\Concerns\InvestorPortalPage;
use App\Services\InvestorPortfolio;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Page 3 of §6.1: the investor's statement, with a date filter and a
 * printable copy (browser "Save as PDF"; dompdf cannot shape Bangla). Lines
 * from every company the person invests in, with a Project filter
 * (18_IMS_ALL_COMPANIES_PLAN.md §4); the printable copy and the monthly PDFs
 * are the open company's.
 */
class Statement extends Page
{
    use InvestorPortalPage;

    protected static ?string $portalRole = 'investor';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.investor.pages.statement';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $until = null;

    /** The Project filter: "<company id>:<project id>", empty = all projects. */
    #[Url]
    public ?string $project = null;

    public static function getNavigationGroup(): ?string
    {
        return __('Overview');
    }

    public static function getNavigationLabel(): string
    {
        return __('Statement');
    }

    public function getTitle(): string
    {
        return __('Statement');
    }

    /** Every company's lines in one list, newest first (18_IMS_ALL_COMPANIES_PLAN.md §4, phase E). */
    public function entries(): Collection
    {
        return app(InvestorPortfolio::class)->statement($this->account(), $this->date($this->from), $this->date($this->until), filled($this->project) ? $this->project : null);
    }

    /** @return array<string, string> */
    public function projectOptions(): array
    {
        return app(InvestorPortfolio::class)->projectOptions($this->account());
    }

    /** The date and project filters. Filament's picker shows the date in the app's local style, not the browser's. */
    public function filtersForm(Schema $schema): Schema
    {
        $projects = $this->projectOptions();

        return $schema
            ->columns(['default' => 2, 'md' => 3])
            ->components([
                DatePicker::make('from')->label(__('From'))->closeOnDateSelection()->live(),
                DatePicker::make('until')->label(__('Until'))->closeOnDateSelection()->live(),
                Select::make('project')
                    ->label(__('Project'))
                    ->options($projects)
                    ->placeholder(__('All projects'))
                    ->visible(count($projects) > 1)
                    ->columnSpan(['default' => 2, 'md' => 1])
                    ->extraInputAttributes(['data-ims-project-filter' => 'true'])
                    ->live(),
            ]);
    }

    public function showsCompanies(): bool
    {
        return app(InvestorPortfolio::class)->spansCompanies($this->account());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label(__('Print / Save as PDF'))
                ->icon(Heroicon::OutlinedPrinter)
                ->url(fn (): string => route('filament.investor.reports.statement', array_filter(['from' => $this->date($this->from)?->toDateString(), 'until' => $this->date($this->until)?->toDateString(), 'print' => 1])))
                ->openUrlInNewTab(),
        ];
    }

    protected function date(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            // The picker's live value may carry a time ("2026-07-01 00:00:00").
            return Carbon::createFromFormat('Y-m-d', substr($value, 0, 10))->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
