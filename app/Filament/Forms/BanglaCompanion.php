<?php

namespace App\Filament\Forms;

use App\Services\CompanyContext;
use App\Services\ContentTranslationService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * The Bangla field under an English admin field. It is stored as `translations.{field}.bn`
 * (App\Models\Concerns\HasTranslations).
 *
 * Nothing is translated on its own. The AI icon inside a Bangla field fills it in from the English text when the admin
 * clicks it, and the "Translate all to Bangla" button of a page does the same for every Bangla field on the page whose
 * English field has text. Each fill only sets the form: the admin checks the text, corrects it if needed and saves, and
 * nothing reaches the database before that.
 */
final class BanglaCompanion
{
    /**
     * The English field followed by its Bangla companion. $visible gives the companion the same visibility rule as its
     * English field.
     *
     * @return array<int, Field>
     */
    public static function pair(Field $english, string $field, ?Closure $visible = null): array
    {
        $companion = match (true) {
            $english instanceof RichEditor => self::richText($field),
            $english instanceof MarkdownEditor => self::markdown($field),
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

    /**
     * Like pair(), for an English field whose name is a path inside a JSON column ("site_design.header.tagline"): the
     * Bangla text is kept next to it, in "site_design.header.translations.tagline.bn", where the column's cleaner keeps
     * it (StorefrontSiteDesign; 2026-12-18), instead of in the record's own `translations`.
     *
     * @return array<int, Field>
     */
    public static function nested(Field $english, ?Closure $visible = null): array
    {
        $name = $english->getName();
        $cut = strrpos($name, '.');
        $path = ($cut === false ? '' : substr($name, 0, $cut + 1)).'translations.'.($cut === false ? $name : substr($name, $cut + 1)).'.bn';

        $action = Action::make('translateToBangla'.str_replace(['.', '-'], '_', ucfirst($name)))
            ->label(__('Translate to Bangla'))
            ->icon('heroicon-o-sparkles')
            ->iconButton()
            ->tooltip(__('Translate to Bangla'))
            ->action(function (Get $get, Set $set) use ($name, $path): void {
                self::translateInto($name, $get($name), $set, $path);
            });

        $companion = $english instanceof Textarea
            ? Textarea::make($path)->rows(2)->hintAction($action)
            : TextInput::make($path)->suffixAction($action);

        $companion->label(__('Bangla version'))->infoTip(self::hint())->columnSpanFull();

        if ($visible !== null) {
            $companion->visible($visible);
        }

        return [$english, $companion];
    }

    public static function text(string $field): TextInput
    {
        return TextInput::make(self::path($field))
            ->label(__('Bangla version'))
            ->infoTip(self::hint())
            ->suffixAction(self::translateAction($field))
            ->columnSpanFull();
    }

    public static function textarea(string $field): Textarea
    {
        return Textarea::make(self::path($field))
            ->label(__('Bangla version'))
            ->rows(2)
            ->infoTip(self::hint())
            ->hintAction(self::translateAction($field))
            ->columnSpanFull();
    }

    public static function richText(string $field): RichEditor
    {
        return RichEditor::make(self::path($field))
            ->label(__('Bangla version'))
            ->infoTip(self::hint())
            ->hintAction(self::translateAction($field))
            ->columnSpanFull();
    }

    /** A Markdown box, for text the website renders from Markdown (a blog post). Same toolbar as the English box. */
    public static function markdown(string $field): MarkdownEditor
    {
        return MarkdownEditor::make(self::path($field))
            ->label(__('Bangla version'))
            ->toolbarButtons(self::markdownToolbar())
            ->infoTip(self::hint())
            ->hintAction(self::translateAction($field))
            ->columnSpanFull();
    }

    /**
     * The Markdown toolbar without "attach files": a picture attached there would go to the default disk, not to the
     * company's public storage, and the website could not show it.
     *
     * @return array<int, array<int, string>>
     */
    public static function markdownToolbar(): array
    {
        return [
            ['bold', 'italic', 'strike', 'link'],
            ['heading'],
            ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
            ['table'],
            ['undo', 'redo'],
        ];
    }

    /** The AI icon of a Bangla field. It translates the English field into this field, and only when it is clicked. */
    public static function translateAction(string $field): Action
    {
        return Action::make('translateToBangla'.ucfirst($field))
            ->label(__('Translate to Bangla'))
            ->icon('heroicon-o-sparkles')
            ->iconButton()
            ->tooltip(__('Translate to Bangla'))
            ->action(function (Get $get, Set $set) use ($field): void {
                self::translateInto($field, $get($field), $set);
            });
    }

    /**
     * The "Translate all to Bangla" button of a page, for the page's header actions. Every Bangla field of the page
     * whose English field holds text is filled in; a Bangla field whose English field is empty is left as it is.
     */
    public static function translateAllAction(): Action
    {
        return Action::make('translateAllToBangla')
            ->label(__('Translate all to Bangla'))
            ->icon('heroicon-o-sparkles')
            ->color('gray')
            ->action(function ($livewire): void {
                self::translatePage($livewire);
            });
    }

    /**
     * Fills the Bangla fields of the page's form from their English fields, in the form state only. An AI model can need
     * several requests, so the time limit is raised for this action and put back afterwards: a raised limit must not
     * carry over into the rest of the process (the test run, a queue worker).
     */
    private static function translatePage(object $livewire): void
    {
        $previousLimit = (int) ini_get('max_execution_time');
        set_time_limit(300);

        try {
            self::fillPageFields($livewire);
        } finally {
            set_time_limit($previousLimit);
        }
    }

    /** The page's Bangla fields filled in from their English fields (see translatePage). */
    private static function fillPageFields(object $livewire): void
    {
        // The state names of every field on the page, hidden ones included (for example "name" and "translations.name.bn").
        $names = [];

        foreach ($livewire->getSchema('form')?->getFlatFields(withHidden: true) ?? [] as $field) {
            $names[] = $field->getName();
        }

        $pairs = [];

        foreach ($names as $name) {
            if (preg_match('/^translations\.(.+)\.bn$/', (string) $name, $match) === 1 && in_array($match[1], $names, true)) {
                $pairs[$match[1]] = (string) $name;
            } elseif (preg_match('/^(.+\.)translations\.([^.]+)\.bn$/', (string) $name, $match) === 1 && in_array($match[1].$match[2], $names, true)) {
                // A nested() pair: "site_design.header.translations.tagline.bn" belongs to "site_design.header.tagline".
                $pairs[$match[1].$match[2]] = (string) $name;
            }
        }

        if ($pairs === []) {
            Notification::make()->info()->title(__('No Bangla fields on this page.'))->send();

            return;
        }

        $data = (array) $livewire->data;
        $englishTexts = [];

        foreach (array_keys($pairs) as $english) {
            $text = self::englishText(data_get($data, $english));

            if ($text !== null) {
                $englishTexts[$english] = $text;
            }
        }

        if ($englishTexts === []) {
            Notification::make()->info()->title(__('No English text to translate on this page.'))->send();

            return;
        }

        $service = self::service();

        // Text that is already Bangla is copied without the service, so only the other texts need a setup.
        $needsSetup = collect($englishTexts)->contains(fn (string $text): bool => ! ContentTranslationService::containsBangla($text));

        if ($needsSetup && ($problem = $service->problem()) !== null) {
            Notification::make()->warning()->title($problem)->send();

            return;
        }

        $filled = 0;
        $failed = 0;

        foreach ($englishTexts as $english => $text) {
            $bangla = $service->toBangla($text);

            if ($bangla === null) {
                $failed++;

                continue;
            }

            data_set($data, $pairs[$english], $bangla);
            $filled++;
        }

        $livewire->data = $data;

        if ($filled > 0) {
            Notification::make()
                ->success()
                ->title(__('Bangla filled in for :count field(s). Check it, then save.', ['count' => $filled]))
                ->send();
        }

        if ($failed > 0) {
            Notification::make()
                ->warning()
                ->title(__(':count field(s) could not be translated. Check the translation settings, or type them by hand.', ['count' => $failed]))
                ->send();
        }
    }

    /** Writes the Bangla version of one English text into its Bangla field, after the checks an admin needs to see. */
    private static function translateInto(string $field, mixed $english, Set $set, ?string $path = null): void
    {
        $text = self::englishText($english);

        if ($text === null) {
            Notification::make()->warning()->title(__('Write the English text first.'))->send();

            return;
        }

        $service = self::service();

        if (! ContentTranslationService::containsBangla($text) && ($problem = $service->problem()) !== null) {
            Notification::make()->warning()->title($problem)->send();

            return;
        }

        $bangla = $service->toBangla($text);

        if ($bangla === null) {
            Notification::make()
                ->warning()
                ->title(__('The Bangla version could not be made. Check the translation settings, or type it by hand.'))
                ->send();

            return;
        }

        $set($path ?? self::path($field), $bangla);
    }

    /**
     * The English text of a field, as plain text or HTML, or null for an empty field. A rich-text box holds a document
     * while the form is open, so it is turned into HTML first.
     */
    private static function englishText(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = RichContentRenderer::make($value)->toHtml();
        }

        if (! is_string($value) || trim(strip_tags($value)) === '') {
            return null;
        }

        return trim($value);
    }

    /** The service of the company the panel is working in. */
    private static function service(): ContentTranslationService
    {
        return ContentTranslationService::forCompany(app(CompanyContext::class)->company()?->getKey());
    }

    private static function hint(): string
    {
        return __('Click the AI icon to fill this in from the English text. Nothing is translated on its own. Check the text, correct it if needed, then save.');
    }
}
