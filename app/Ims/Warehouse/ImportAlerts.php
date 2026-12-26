<?php

namespace App\Ims\Warehouse;

use App\Http\Controllers\Api\MobileApp\OfficeWarehouseController;
use App\Models\Purchase;
use Carbon\CarbonImmutable;

/**
 * When an import counts as late or stuck at the port (owner 2026-12-10:
 * "do it the way industrial ERPs do"). The rules follow the usual import
 * tracking in ERP systems:
 *
 * - Late: the expected arrival date (ETA) has passed and the goods have not
 *   reached the port yet. ETA = the earliest ETA of the purchase's open
 *   shipments, else the LC file's ETA. No ETA = never "late".
 * - Stuck at the port: the goods have been at the port longer than the
 *   port's free storage time. After that the port charges storage and the
 *   shipping line charges demurrage, so every extra day costs money.
 *   Chattogram gives 4 free days after landing.
 */
class ImportAlerts
{
    /** Free storage days at the port after landing (Chattogram: 4). */
    public const PORT_FREE_DAYS = 4;

    /** An approval waiting longer than this is overdue (the usual 48-hour approval target). */
    public const APPROVAL_SLA_DAYS = 2;

    /** Statuses before the goods reach the port. */
    public const BEFORE_PORT = [
        Purchase::STATUS_CHINA_PURCHASED,
        Purchase::STATUS_FACTORY_PICKUP,
        Purchase::STATUS_CHINA_PORT_SHIPPED,
        Purchase::STATUS_CHINA_AIRPORT_SHIPPED,
    ];

    /** Relations a purchase needs for these checks (eager-load them on lists). */
    public const RELATIONS = [
        'shipments:id,purchase_id,estimated_arrival,received_at,status',
        'lcFile:id,purchase_id,stage,eta',
    ];

    /**
     * @return array{eta: string|null, late: bool, days_late: int, at_port_since: string|null, days_at_port: int, port_overdue: bool}
     */
    public static function for(Purchase $purchase, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $status = (string) $purchase->status;

        $eta = $purchase->shipments
            ->filter(fn ($shipment): bool => $shipment->received_at === null && $shipment->estimated_arrival !== null && $shipment->status !== 'cancelled')
            ->map(fn ($shipment) => CarbonImmutable::parse($shipment->estimated_arrival))
            ->sort()
            ->first();
        $eta ??= $purchase->lcFile?->eta ? CarbonImmutable::parse($purchase->lcFile->eta) : null;

        $daysLate = 0;
        if ($eta !== null && in_array($status, self::BEFORE_PORT, true) && $eta->lessThan($today)) {
            $daysLate = (int) $eta->diffInDays($today);
        }

        $atPortSince = null;
        $daysAtPort = 0;
        if (in_array($status, OfficeWarehouseController::AT_PORT_STATUSES, true)) {
            $arrived = ($purchase->statusTransitions()
                ->where('to_status', Purchase::STATUS_CHITTAGONG_ARRIVED)
                ->latest('id')
                ->first()
                ?? $purchase->statusTransitions()->whereIn('to_status', OfficeWarehouseController::AT_PORT_STATUSES)->oldest('id')->first())
                ?->happenedAt();

            if ($arrived !== null) {
                $atPortSince = CarbonImmutable::parse($arrived)->startOfDay();
                $daysAtPort = (int) $atPortSince->diffInDays($today);
            }
        }

        return [
            'eta' => $eta?->toDateString(),
            'late' => $daysLate > 0,
            'days_late' => $daysLate,
            'at_port_since' => $atPortSince?->toDateString(),
            'days_at_port' => $daysAtPort,
            'port_overdue' => $daysAtPort > self::PORT_FREE_DAYS,
        ];
    }
}
