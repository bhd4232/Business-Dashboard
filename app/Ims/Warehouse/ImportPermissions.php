<?php

namespace App\Ims\Warehouse;

/**
 * Which permissions open the import journey (ImportJourneyActions) on each side of the app:
 * the CEO / staff Warehouse checks the ERP's "purchasing.*" ones, the Manager portal the web
 * Trade Portal's "trade.purchases" (Goods in), as its web page does
 * (docs/mobile-app/MANAGER-PORTAL-PLAN.md §4).
 */
final class ImportPermissions
{
    public function __construct(
        public readonly string $view,
        public readonly string $create,
        public readonly string $update,
    ) {}

    /** The CEO / staff Warehouse (OfficeWarehouseController). */
    public static function office(): self
    {
        return new self('purchasing.view', 'purchasing.create', 'purchasing.update');
    }

    /** The Manager portal (OfficeTradeImportController): the web Trade "Goods in" permission. */
    public static function trade(): self
    {
        return new self('trade.purchases', 'trade.purchases', 'trade.purchases');
    }
}
