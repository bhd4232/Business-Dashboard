<?php

namespace App\Filament\Resources\ResellerTeamCommissions\Pages;

use App\Filament\Concerns\HasListPageDesign;
use App\Filament\Resources\ResellerTeamCommissions\ResellerTeamCommissionResource;
use App\Models\ResellerTeamCommission;
use App\Support\CsvSafe;
use App\Support\InfoTip;
use App\Support\LocalTime;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListResellerTeamCommissions extends ListRecords
{
    use HasListPageDesign;

    protected static string $resource = ResellerTeamCommissionResource::class;

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Team commissions'),
            __('One row per order of a team member: what the member paid for the products, what the company gets of it and the leader\'s share. The rows follow the orders and cannot be changed by hand. The totals leave cancelled orders out. A share on hold is decided on the leader\'s own page.'),
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label(__('Download CSV'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => Auth::user()?->hasPermission('reports.export') ?? false)
                ->action(fn (): StreamedResponse => $this->downloadCsv()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return parent::content($schema)->components([
            EmbeddedTable::make(),
        ]);
    }

    /** The rows of the table as it is filtered and sorted now. */
    protected function downloadCsv(): StreamedResponse
    {
        abort_unless(Auth::user()?->hasPermission('reports.export') ?? false, 403);

        $query = $this->getFilteredSortedTableQuery()->with(['order', 'leader', 'member']);

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            // Byte-order mark: Excel then reads the file as UTF-8, so Bangla stays readable.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [__('Date'), __('Order'), __('Team leader'), __('Team member'), __('Member paid'), __('Company gets'), __('Leader\'s share'), __('On hold'), __('Status'), __('Payable since')]);

            foreach ($query->lazy(500) as $row) {
                /** @var ResellerTeamCommission $row */
                fputcsv($handle, CsvSafe::row([
                    $row->created_at?->copy()->setTimezone(LocalTime::zone())->format('Y-m-d H:i'),
                    $row->order?->order_number,
                    $row->leader?->name,
                    $row->member?->name,
                    self::amount((float) $row->company_amount + (float) $row->amount),
                    self::amount($row->company_amount),
                    self::amount($row->amount),
                    self::amount($row->held_amount),
                    $row->stateLabel(),
                    $row->payable_at?->copy()->setTimezone(LocalTime::zone())->format('Y-m-d H:i'),
                ]));
            }

            fclose($handle);
        }, 'team-commissions-'.LocalTime::today().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected static function amount(mixed $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
