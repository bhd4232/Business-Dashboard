<?php

namespace App\Filament\Support;

use App\Support\BanglaDigits;

/**
 * A badge that is only a count ("12", "1,250") is shown in Bangla digits in Bangla (owner request 2026-11-18). Text with
 * letters or symbols in it (a status, an identifier) is left exactly as it is.
 */
trait LocalizesCountBadge
{
    public function getBadge(): ?string
    {
        $badge = parent::getBadge();

        return is_string($badge) && preg_match('/^[0-9][0-9,.]*$/', $badge) === 1 ? BanglaDigits::localize($badge) : $badge;
    }
}
