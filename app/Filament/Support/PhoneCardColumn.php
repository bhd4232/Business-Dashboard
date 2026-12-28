<?php

namespace App\Filament\Support;

use Closure;
use Filament\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * The phone card of a simple list row, for a list page that uses HasCardListPage: the resource says what the card
 * shows, and the shared view draws it. The column is hidden from the medium width up, where the table keeps its
 * own columns.
 *
 * The keys of the array, all optional but the title: title, phone (it calls), sub (one short line under the title),
 * badge (a word at the right) with badgeColor, aside (short text at the right), image (a small picture), body (the
 * main line), meta (short facts) and note (small grey text). Blank values are left out.
 */
final class PhoneCardColumn
{
    public static function make(Closure $card): ViewColumn
    {
        return ViewColumn::make('phone_card')
            ->view('filament.components.phone-card')
            ->viewData(fn (Model $record): array => ['card' => $card($record)])
            ->label('')
            ->hiddenFrom('md');
    }
}
