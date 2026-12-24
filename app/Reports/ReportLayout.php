<?php

namespace App\Reports;

/**
 * Charts and grouped tables sit two in a row on a wide screen; the wide ones take a whole row.
 */
final class ReportLayout
{
    /**
     * Which items take the whole row. A half-width one with nothing beside it (the next is wide, or it is
     * the last) takes it too, so no half of a row is left empty.
     *
     * @param  array<int, ReportChart|ReportBreakdown>  $items  in the order they are drawn
     * @return array<int, bool>
     */
    public static function fullRows(array $items): array
    {
        $full = [];
        $alone = null;

        foreach ($items as $index => $item) {
            $full[$index] = $item->wide;

            if ($item->wide) {
                if ($alone !== null) {
                    $full[$alone] = true;
                }

                $alone = null;
            } else {
                // A second half-width one fills the row the first one opened.
                $alone = $alone === null ? $index : null;
            }
        }

        if ($alone !== null) {
            $full[$alone] = true;
        }

        return $full;
    }
}
