<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\Company;
use App\Models\Customer;
use App\Services\ResellerBalanceStatementService;
use App\Support\BanglaPdf;
use App\Support\CsvSafe;
use App\Support\InfoTip;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The reseller's balance statement (owner request 2026-11-15): every movement
 * of the deposit and of the withdrawable earnings on one page, newest first,
 * with the balance after each. Read-only and scoped to the logged-in reseller.
 * It can be narrowed to a period or one part and downloaded as CSV or PDF.
 */
class Statement extends Page
{
    use ForApprovedResellers;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.reseller.pages.statement';

    public int $limit = 30;

    /** @var array<string, mixed>|null */
    protected ?array $built = null;

    /** @var array{from?: ?string, until?: ?string, part?: ?string}|null */
    public ?array $range = [];

    public function mount(): void
    {
        $this->filtersForm->fill();
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 2, 'md' => 3])->schema([
                    DatePicker::make('from')->label(__('From'))->live(),
                    DatePicker::make('until')->label(__('Until'))->live(),
                    Select::make('part')
                        ->label(__('Type'))
                        ->options([ResellerBalanceStatementService::PART_DEPOSIT => __('Deposit'), ResellerBalanceStatementService::PART_EARNINGS => __('Earnings')])
                        ->placeholder(__('All'))
                        ->live()
                        ->columnSpan(['default' => 2, 'md' => 1]),
                ]),
            ])
            ->statePath('range');
    }

    /** The lines the filters leave, newest first. */
    public function rows(): Collection
    {
        return app(ResellerBalanceStatementService::class)->filtered(
            $this->statement(), $this->range['from'] ?? null, $this->range['until'] ?? null, $this->range['part'] ?? null,
        );
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label(__('Download CSV'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->downloadCsv()),
            Action::make('pdf')
                ->label(__('Download PDF'))
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->downloadPdf()),
        ];
    }

    protected function downloadCsv(): StreamedResponse
    {
        $csv = static::csv($this->rows());

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, 'balance-statement-'.LocalTime::today().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function downloadPdf(): StreamedResponse
    {
        $pdf = static::pdf($this->reseller(), $this->company(), $this->statement(), $this->rows(), $this->range['from'] ?? null, $this->range['until'] ?? null);

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf;
        }, 'balance-statement-'.LocalTime::today().'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** The lines as a CSV file: here and in the StorX panel's API. */
    public static function csv(Collection $rows): string
    {
        $handle = fopen('php://temp', 'w+');
        // Byte-order mark: Excel then reads the file as UTF-8, so Bangla stays readable.
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [__('Date'), __('Type'), __('Description'), __('Order'), __('Amount'), __('Balance')]);

        foreach ($rows as $row) {
            fputcsv($handle, CsvSafe::row([
                $row['date']?->copy()->setTimezone(LocalTime::zone())->format('Y-m-d H:i'),
                $row['part'] === ResellerBalanceStatementService::PART_DEPOSIT ? __('Deposit') : __('Earnings'),
                $row['description'],
                $row['order'],
                number_format($row['amount'], 2, '.', ''),
                number_format($row['balance'], 2, '.', ''),
            ]));
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * The lines as a PDF: here and in the StorX panel's API.
     *
     * @param  array<string, mixed>  $statement  ResellerBalanceStatementService::build()
     */
    public static function pdf(Customer $reseller, ?Company $company, array $statement, Collection $rows, ?string $from, ?string $until): string
    {
        $html = view('reseller.statement-pdf', [
            'reseller' => $reseller,
            'company' => $company,
            'statement' => $statement,
            'rows' => $rows,
            'from' => $from,
            'until' => $until,
            'currency' => $company?->currency ?: 'BDT',
        ])->render();

        return BanglaPdf::render($html, __('Balance statement'), 'A4');
    }

    public function getTitle(): string
    {
        return __('Balance statement');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Balance statement'),
            __('Every movement of your balance in one place: money added to or taken from your deposit, profits that became withdrawable, withdrawals, and what the store took for an order or gave back. The balance after each line is your deposit and withdrawable earnings together. Profits still waiting for delivery are not part of the balance yet.'),
        );
    }

    public static function getNavigationLabel(): string
    {
        return __('Balance statement');
    }

    /** @return array<string, mixed> */
    public function statement(): array
    {
        return $this->built ??= app(ResellerBalanceStatementService::class)->build($this->reseller());
    }

    public function showMore(): void
    {
        $this->limit += 30;
    }
}
