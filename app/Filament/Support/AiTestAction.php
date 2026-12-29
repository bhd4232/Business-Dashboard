<?php

namespace App\Filament\Support;

use App\Services\Ai\AiConnectionCheck;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * The "Test" button beside an AI API key: it tries the settings as typed, before they are saved, and says what
 * happened.
 */
final class AiTestAction
{
    /** @param  Closure(Get): array{status: string, message: string}  $check */
    public static function make(string $name, Closure $check, ?string $label = null): Action
    {
        return Action::make($name)
            ->label($label ?? __('Test'))
            ->icon(Heroicon::OutlinedBeaker)
            ->color('gray')
            ->action(function (Get $get) use ($check): void {
                $answer = $check($get);
                $notification = Notification::make()->title($answer['message']);

                match ($answer['status']) {
                    AiConnectionCheck::OK => $notification->success(),
                    AiConnectionCheck::FAILED => $notification->danger()->persistent(),
                    default => $notification->warning(),
                };

                $notification->send();
            });
    }

    /**
     * The key to try: the one typed, else the saved one. The saved key is only sent to the address it was saved
     * for, so changing the address and pressing Test can never send it somewhere else.
     */
    public static function key(mixed $typed, ?string $saved, mixed $typedAddress, ?string $savedAddress): string
    {
        $typed = trim((string) $typed);

        if ($typed !== '') {
            return $typed;
        }

        return trim((string) $typedAddress) === trim((string) $savedAddress) ? (string) $saved : '';
    }
}
