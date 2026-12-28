<?php

namespace App\Support;

use Closure;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use WeakMap;

/**
 * A fact about every row of a table page that costs a query (does this order have a twin, is this transaction ID used
 * elsewhere): worked out once for the whole page and then read row by row, instead of one query per row.
 */
final class TableRowFacts
{
    /** @var WeakMap<object, array<string, array<int|string, mixed>>>|null keyed by the page's records, so a new page starts empty */
    private static ?WeakMap $pages = null;

    /**
     * @param  Closure(Collection<int, Model>): array<int|string, mixed>  $forAll  the facts of these records, keyed by record id
     * @return mixed the fact of $record, or null when there is none
     */
    public static function get(string $name, Model $record, ?object $livewire, Closure $forAll): mixed
    {
        $page = $livewire instanceof HasTable ? $livewire->getTableRecords() : null;
        $records = $page === null ? collect() : collect($page instanceof Collection ? $page->all() : $page->items());

        if (! $records->contains(fn ($row): bool => $row instanceof Model && $row->is($record))) {
            return $forAll(collect([$record]))[$record->getKey()] ?? null;
        }

        self::$pages ??= new WeakMap;
        $facts = self::$pages[$page] ?? [];

        if (! array_key_exists($name, $facts)) {
            $facts[$name] = $forAll($records);
            self::$pages[$page] = $facts;
        }

        return $facts[$name][$record->getKey()] ?? null;
    }
}
