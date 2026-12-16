<?php

namespace App\Support;

/**
 * Shared attributes for a Filament stat card that opens a drilldown modal.
 *
 * Stats with `wire:click` render as plain `<div>` cards. Making them
 * `role="button"` + `tabindex="0"` lets keyboard users reach them, and the
 * keydown handler mirrors a native button: Enter/Space activate the same
 * wire:click action as a pointer click. See tests/Feature/KeyboardFocusTest.php.
 */
final class DrilldownStat
{
    /**
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    public static function attributes(string $wireClick, array $extra = []): array
    {
        return array_merge($extra, [
            'wire:click' => $wireClick,
            'role' => 'button',
            'tabindex' => '0',
            'x-on:keydown' => 'if ($event.key === \'Enter\' || $event.key === \' \') { $event.preventDefault(); $el.click(); }',
        ]);
    }
}
