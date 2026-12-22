<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Services\ResellerBalanceStatementService;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The reseller's balance statement (owner request 2026-11-15): every movement
 * of the deposit and of the withdrawable earnings on one page, newest first,
 * with the balance after each. Read-only and scoped to the logged-in reseller.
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
