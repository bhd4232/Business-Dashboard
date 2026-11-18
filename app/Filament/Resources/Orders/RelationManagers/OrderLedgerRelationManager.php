<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Support\MoneyFormatter;
use Filament\Resources\RelationManagers\RelationManager;

/**
 * Shared presentation for the four order ledgers.
 *
 * The ledgers use the same collapsible card as the order page's upper folds:
 * a summary row with a title, a short count/total, and a chevron. Filled
 * ledgers open by default; empty ledgers stay closed.
 */
abstract class OrderLedgerRelationManager extends RelationManager
{
    protected string $view = 'filament.orders.ledger-relation-manager';

    /**
     * Number of records in the ledger. Implementations may include trashed
     * rows when their table is showing Trash.
     */
    abstract public function ledgerCount(): int;

    /**
     * Short summary shown next to the ledger title.
     */
    abstract public function ledgerSummary(int $count): string;

    /**
     * @return array{ledgerTitle: string, ledgerSummary: string, ledgerOpen: bool}
     */
    protected function getViewData(): array
    {
        $count = $this->ledgerCount();
        $pageClass = $this->getPageClass();

        $title = $pageClass
            ? static::getTitle($this->getOwnerRecord(), $pageClass)
            : (static::$title ?? static::getRelationshipTitle());

        return [
            'ledgerTitle' => $title,
            'ledgerSummary' => $this->ledgerSummary($count),
            'ledgerOpen' => $count > 0,
        ];
    }

    /**
     * Compact money for the summary row, e.g. ৳2.5k instead of a long amount.
     */
    protected function compactMoney(float $amount): string
    {
        $symbol = MoneyFormatter::symbol('BDT');
        $absolute = abs($amount);

        $number = match (true) {
            $absolute >= 1_000_000 => rtrim(rtrim(number_format($absolute / 1_000_000, 2, '.', ''), '0'), '.').'m',
            $absolute >= 1_000 => rtrim(rtrim(number_format($absolute / 1_000, 1, '.', ''), '0'), '.').'k',
            default => MoneyFormatter::screenNumber($absolute),
        };

        return ($amount < 0 ? '-' : '').$symbol.$number;
    }
}
