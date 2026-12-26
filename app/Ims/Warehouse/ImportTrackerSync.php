<?php

namespace App\Ims\Warehouse;

use App\Models\Container;
use App\Models\LcFile;
use App\Models\Purchase;
use App\Models\Shipment;

/**
 * One tap keeps the import's trackers in step (owner decision 2026-12-10).
 *
 * The ERP has four trackers that used to be moved one by one: the purchase's journey
 * steps (Purchase::FLOW / AIR_FLOW), the LC file's stage (LcFile::STAGES), the shipment's
 * status (Shipment::STATUSES) and the container's status (Container::STATUSES). A step is
 * still moved by hand; this service then brings the other three along. A tracker only
 * ever moves forward, a cancelled one is left alone, and one that does not exist (a TT
 * import has no LC file, an air import often no container) is skipped.
 */
class ImportTrackerSync
{
    /** Purchase step => [LC stage, shipment status, container status]; null = leave it. */
    public const STEP_TARGETS = [
        Purchase::STATUS_CHINA_PORT_SHIPPED => ['on_vessel', 'in_transit', 'in_transit'],
        Purchase::STATUS_CHINA_AIRPORT_SHIPPED => ['on_vessel', 'in_transit', 'in_transit'],
        Purchase::STATUS_CHITTAGONG_ARRIVED => ['port_clearance', 'customs', 'customs'],
        Purchase::STATUS_DHAKA_AIRPORT_ARRIVED => ['port_clearance', 'customs', 'customs'],
        Purchase::STATUS_CHITTAGONG_UNLOADED => [null, null, 'released'],
        Purchase::STATUS_CUSTOMS_CLEARED => [null, null, 'released'],
        Purchase::STATUS_RECEIVED => ['cleared', 'received', 'released'],
    ];

    /** Step => the shipment / container day that step fills in (see afterPurchaseStep()). */
    public const STEP_DAYS = [
        Purchase::STATUS_CHINA_PORT_SHIPPED => 'shipped_at',
        Purchase::STATUS_CHINA_AIRPORT_SHIPPED => 'shipped_at',
        Purchase::STATUS_CHITTAGONG_ARRIVED => 'actual_arrival',
        Purchase::STATUS_DHAKA_AIRPORT_ARRIVED => 'actual_arrival',
        Purchase::STATUS_RECEIVED => 'received_at',
    ];

    /** The LC stage an uploaded bank LC copy means. */
    public const LC_COPY_STAGE = 'lc_opened';

    /** After a purchase moved to its current step, which happened on $date (Y-m-d). */
    public function afterPurchaseStep(Purchase $purchase, string $date): void
    {
        $targets = self::STEP_TARGETS[$purchase->status] ?? null;

        if ($targets === null) {
            return;
        }

        [$lcStage, $shipmentStatus, $containerStatus] = $targets;

        if ($lcStage !== null && ($file = $purchase->lcFile()->first()) !== null) {
            $this->moveLcForward($file, $lcStage);
        }

        foreach ($purchase->shipments()->with('container')->get() as $shipment) {
            if ($shipmentStatus !== null && $this->isAhead(Shipment::STATUSES, (string) $shipment->status, $shipmentStatus)) {
                $changes = ['status' => $shipmentStatus];
                if ($shipmentStatus === 'in_transit' && $shipment->shipped_at === null) {
                    $changes['shipped_at'] = $date;
                }
                if ($shipmentStatus === 'received' && $shipment->received_at === null) {
                    $changes['received_at'] = $date;
                }
                $shipment->update($changes);
            }

            $container = $shipment->container;
            if ($containerStatus !== null && $container instanceof Container
                && $this->isAhead(Container::STATUSES, (string) $container->status, $containerStatus)) {
                $changes = ['status' => $containerStatus];
                if (in_array($containerStatus, ['customs', 'released'], true) && $container->actual_arrival === null) {
                    $changes['actual_arrival'] = $date;
                }
                $container->update($changes);
            }
        }
    }

    /**
     * A finished step's day was corrected from $from to $to (Y-m-d): the day it had filled in on the
     * shipment or container moves with it. Another day, typed by hand there, is left alone.
     */
    public function afterStepDayCorrected(Purchase $purchase, string $step, string $from, string $to): void
    {
        $column = self::STEP_DAYS[$step] ?? null;

        if ($column === null || $from === $to) {
            return;
        }

        foreach ($purchase->shipments()->with('container')->get() as $shipment) {
            $record = $column === 'actual_arrival' ? $shipment->container : $shipment;

            if ($record !== null && $record->{$column}?->toDateString() === $from) {
                $record->update([$column => $to]);
            }
        }
    }

    /** After the bank's LC copy was uploaded for this purchase. */
    public function afterLcCopy(Purchase $purchase): void
    {
        if (($file = $purchase->lcFile()->first()) !== null) {
            $this->moveLcForward($file, self::LC_COPY_STAGE);
        }
    }

    protected function moveLcForward(LcFile $file, string $stage): void
    {
        if ($this->isAhead(LcFile::STAGES, (string) $file->stage, $stage)) {
            $file->update(['stage' => $stage]);
        }
    }

    /**
     * True when $target comes after $current in the tracker's own order. A cancelled or
     * unknown current value is never moved.
     *
     * @param  array<string, string>  $order
     */
    protected function isAhead(array $order, string $current, string $target): bool
    {
        $keys = array_keys($order);
        $from = $current === '' ? -1 : array_search($current, $keys, true);
        $to = array_search($target, $keys, true);

        if ($from === false || $to === false || $current === 'cancelled') {
            return false;
        }

        return $to > $from;
    }
}
