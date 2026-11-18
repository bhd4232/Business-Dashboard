<?php

namespace App\Filament\Resources\Products\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;

/**
 * The product page's supporting tables are stacked folds, matching the cards
 * above them instead of sitting behind Filament's relation-manager tabs.
 * Filled sections open by default; empty ones stay closed.
 */
abstract class ProductLedgerRelationManager extends RelationManager
{
    protected string $view = 'filament.products.ledger-relation-manager';

    abstract public function ledgerCount(): int;

    abstract public function ledgerSummary(int $count): string;

    /**
     * @return array{ledgerTitle: string, ledgerSummary: string, ledgerOpen: bool}
     */
    protected function getViewData(): array
    {
        $count = $this->ledgerCount();

        return [
            'ledgerTitle' => __(static::$title ?? static::getRelationshipTitle()),
            'ledgerSummary' => $this->ledgerSummary($count),
            'ledgerOpen' => $count > 0,
        ];
    }
}
