<?php

namespace App\Filament\Forms;

use App\Services\CompanyContext;
use App\Services\ContentTranslationService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * The Bangla field under an English admin field. It is stored as `translations.{field}.bn`
 * (App\Models\Concerns\HasTranslations).
 *
 * When the admin leaves the English field and the Bangla field is still empty, the Bangla text is filled in from the
 * English text (ContentTranslationService). The admin then checks it, corrects it if needed and saves. Nothing is
 * filled in without the company's Translation API key, and a Bangla text that is already written is never replaced.
 * "Translate again" fills the Bangla field again on purpose. An English field that already holds Bangla is copied.
 */
final class BanglaCompanion
{
    /**
     * The English field, which fills in its Bangla companion when it loses focus, followed by that companion.
     * $visible gives the companion the same visibility rule as its English field.
     *
     * @return array<int, Field>
     */
    public static function pair(Field $english, string $field, ?Closure $visible = null): array
    {
        $english->live(onBlur: true)->afterStateUpdated(self::autoFill($field, $english instanceof RichEditor));

        $companion = match (true) {
            $english instanceof RichEditor => self::richText($field),
            $english instanceof Textarea => self::textarea($field),
            default => self::text($field),
        };

        if ($visible !== null) {
            $companion->visible($visible);
        }

        return [$english, $companion];
    }

    public static function path(string $field): string
    {
        return "translations.{$field}.bn";
    }

    public static function text(string $field): TextInput
    {
        return TextInput::make(self::path($field))
            ->label(__('Bangla version'))
            ->infoTip(__('Filled in from the English text when you leave the English field. Check it, correct it if needed and save. Needs the Translation API key in Storefront Settings (Next.js site).'))
            ->suffixAction(self::translateAgain($field))
            ->columnSpanFull();
    }

    public static function textarea(string $field): Textarea
    {
        return Textarea::make(self::path($field))
            ->label(__('Bangla version'))
            ->rows(2)
            ->infoTip(__('Filled in from the English text when you leave the English field. Check it, correct it if needed and save. Needs the Translation API key in Storefront Settings (Next.js site).'))
            ->columnSpanFull();
    }

    public static function richText(string $field): RichEditor
    {
        return RichEditor::make(self::path($field))
            ->label(__('Bangla version'))
            ->infoTip(__('Filled in from the English text when you leave the English field. Check it, correct it if needed and save. Needs the Translation API key in Storefront Settings (Next.js site).'))
            ->columnSpanFull();
    }

    /** The afterStateUpdated hook of an English field: fills the Bangla field only while it is still empty. */
    public static function autoFill(string $field, bool $html = false): Closure
    {
        return function (?string $state, Get $get, Set $set) use ($field, $html): void {
            if (filled($get(self::path($field)))) {
                return;
            }

            self::fillFromEnglish($field, $state, $set, $html);
        };
    }

    /**
     * Writes the Bangla version of an English text into the Bangla field. Without a key nothing happens, and the
     * field's ⓘ says what is needed. A failed call is shown as a warning, and the admin types the Bangla by hand.
     */
    public static function fillFromEnglish(string $field, ?string $english, Set $set, bool $html = false): void
    {
        if (! is_string($english) || trim($english) === '') {
            return;
        }

        $service = ContentTranslationService::forCompany(app(CompanyContext::class)->company()?->getKey());

        if (! $service->hasKey() && ! ContentTranslationService::containsBangla($english)) {
            return;
        }

        $bangla = $service->toBangla($english, $html);

        if ($bangla === null) {
            Notification::make()
                ->warning()
                ->title(__('The Bangla version could not be filled in. Type it by hand.'))
                ->send();

            return;
        }

        $set(self::path($field), $bangla);
    }

    protected static function translateAgain(string $field): Action
    {
        return Action::make('translateAgain'.ucfirst($field))
            ->label(__('Translate again'))
            ->icon('heroicon-o-language')
            ->iconButton()
            ->tooltip(__('Translate again'))
            ->action(function (Get $get, Set $set) use ($field): void {
                self::fillFromEnglish($field, $get($field), $set);
            });
    }
}
