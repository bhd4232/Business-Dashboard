<?php

namespace App\Filament\Forms;

use App\Support\RichText\DescriptionFormats;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Size;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * A description field with three views and a file import (owner request 2026-11-28).
 *
 * The visual editor is the field itself; what is saved is its HTML, as before. Next to it are a switch to the HTML and the
 * Markdown of the same text, and an "Import a file" button that fills the field from a `.md` or `.html` file.
 *
 * - Switching to HTML or Markdown shows the text as that source; switching back shows it in the editor. Text typed in a
 *   source view goes into the field when the box is left, so Save always saves what is on the screen, whichever view is open.
 * - A source box that already says the same as the field is left as it is (an imported Markdown file keeps its own layout
 *   until the text is changed); otherwise it is written again from the field.
 * - HTML and Markdown go through the editor's sanitiser (App\Support\RichText\DescriptionFormats): a script or an event
 *   handler can never come in through a file or a source box.
 * - The switch and the two source boxes are not saved (dehydrated(false)); only the field is.
 */
final class DescriptionEditor
{
    /** Upload limit of an imported file, in kilobytes: a description is text. */
    private const MAX_FILE_KB = 2048;

    /**
     * The English field and its Bangla companion, each with the three views and the import.
     *
     * @return array<int, Component>
     */
    public static function pair(RichEditor $english, string $field, ?Closure $visible = null): array
    {
        return array_merge(...array_map(
            fn ($component): array => self::components($component),
            BanglaCompanion::pair($english, $field, $visible),
        ));
    }

    /**
     * The rich editor with the view switch, the import button and the two source boxes.
     *
     * @return array<int, Component>
     */
    public static function components(RichEditor $editor): array
    {
        $name = $editor->getName();
        $slug = str_replace('.', '_', $name);
        $view = "zz_editor.{$slug}.view";
        $htmlPath = "zz_editor.{$slug}.html";
        $markdownPath = "zz_editor.{$slug}.markdown";

        // The editor stays in the form (so its rules, such as "required", still apply) and is only hidden in a source view.
        $editor
            ->dehydratedWhenHidden()
            ->extraFieldWrapperAttributes(fn (Get $get): array => ($get($view) ?? 'visual') === 'visual' ? [] : ['style' => 'display:none'], merge: true);

        // The state of the switch: which view is open. Not saved.
        $state = Hidden::make($view)->default('visual')->dehydrated(false);

        $showView = function (string $target) use ($name, $view, $htmlPath, $markdownPath): Closure {
            return function (Get $get, Set $set) use ($target, $name, $view, $htmlPath, $markdownPath): void {
                $current = DescriptionFormats::htmlOf($get($name));

                if ($target === 'html') {
                    $source = (string) $get($htmlPath);

                    if ($source === '' || DescriptionFormats::cleanHtml($source) !== $current) {
                        $set($htmlPath, $current, shouldCallUpdatedHooks: false);
                    }
                }

                if ($target === 'markdown') {
                    $source = (string) $get($markdownPath);

                    if ($source === '' || DescriptionFormats::markdownToHtml($source) !== $current) {
                        $set($markdownPath, DescriptionFormats::htmlToMarkdown($current), shouldCallUpdatedHooks: false);
                    }
                }

                $set($view, $target, shouldCallUpdatedHooks: false);
            };
        };

        $viewButtons = [];

        foreach (['visual' => __('Visual'), 'html' => 'HTML', 'markdown' => 'Markdown'] as $target => $label) {
            $viewButtons[] = Action::make('show'.Str::studly(str_replace('.', '_', $name)).Str::studly($target))
                ->label($label)
                ->size(Size::Small)
                ->color(fn (Get $get): string => ($get($view) ?? 'visual') === $target ? 'primary' : 'gray')
                ->outlined(fn (Get $get): bool => ($get($view) ?? 'visual') !== $target)
                ->action($showView($target));
        }

        $html = self::sourceBox($htmlPath, $view, 'html')
            ->afterStateUpdated(fn (?string $state, Set $set) => $set($name, DescriptionFormats::cleanHtml($state), shouldCallUpdatedHooks: false));

        $markdown = self::sourceBox($markdownPath, $view, 'markdown')
            ->afterStateUpdated(fn (?string $state, Set $set) => $set($name, DescriptionFormats::markdownToHtml($state), shouldCallUpdatedHooks: false));

        return [
            $state,
            Actions::make([...$viewButtons, self::importAction($name, $view, $htmlPath, $markdownPath)])
                ->key('zz-editor-'.$slug.'-actions')
                ->columnSpanFull(),
            $editor,
            $html,
            $markdown,
        ];
    }

    private static function sourceBox(string $path, string $view, string $shownIn): Textarea
    {
        return Textarea::make($path)
            ->hiddenLabel()
            ->rows(16)
            ->live(onBlur: true)
            ->dehydrated(false)
            ->visible(fn (Get $get): bool => $get($view) === $shownIn)
            ->extraInputAttributes(['dir' => 'ltr', 'spellcheck' => 'false', 'style' => 'font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.8125rem;'])
            ->columnSpanFull();
    }

    private static function importAction(string $name, string $view, string $htmlPath, string $markdownPath): Action
    {
        return Action::make('import'.Str::studly(str_replace('.', '_', $name)).'File')
            ->label(__('Import a file'))
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->size(Size::Small)
            ->modalHeading(__('Import a .md or .html file'))
            ->modalSubmitActionLabel(__('Import'))
            ->schema([
                FileUpload::make('file')
                    ->label(__('File'))
                    ->required()
                    ->storeFiles(false)
                    ->maxSize(self::MAX_FILE_KB)
                    ->acceptedFileTypes(['text/html', 'text/markdown', 'text/x-markdown', 'text/plain', 'application/xhtml+xml', '.md', '.markdown', '.html', '.htm', '.txt'])
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $file = is_array($value) ? reset($value) : $value;

                        if ($file instanceof UploadedFile
                            && ! in_array(strtolower($file->getClientOriginalExtension()), DescriptionFormats::extensions(), true)) {
                            $fail(__('Choose a .md, .markdown, .html or .htm file.'));
                        }
                    })
                    ->infoTip(__('A Markdown (.md) or HTML (.html) file of up to 2 MB. It replaces the text of this field; look it over, then save. Scripts and anything the editor does not support are removed.')),
            ])
            ->action(function (array $data, Set $set) use ($name, $view, $htmlPath, $markdownPath): void {
                $file = $data['file'] ?? null;
                $file = is_array($file) ? reset($file) : $file;

                if (! $file instanceof TemporaryUploadedFile && ! $file instanceof UploadedFile) {
                    return;
                }

                try {
                    $extension = strtolower($file->getClientOriginalExtension());
                    $contents = (string) $file->get();
                    $html = DescriptionFormats::fromFile($contents, $extension);
                } catch (Throwable $exception) {
                    report($exception);

                    Notification::make()->danger()->title(__('The file could not be read.'))->send();

                    return;
                }

                if (trim(strip_tags($html)) === '' && ! str_contains($html, '<img')) {
                    Notification::make()->warning()->title(__('The file has no text to import.'))->send();

                    return;
                }

                $set($name, $html);
                $set($view, 'visual', shouldCallUpdatedHooks: false);

                // The file's own text is kept in its box, so switching to its view shows it as it was written.
                if (DescriptionFormats::formatOfFile($extension) === 'markdown') {
                    $set($markdownPath, DescriptionFormats::stripByteOrderMark($contents), shouldCallUpdatedHooks: false);
                    $set($htmlPath, '', shouldCallUpdatedHooks: false);
                } else {
                    $set($htmlPath, DescriptionFormats::stripByteOrderMark($contents), shouldCallUpdatedHooks: false);
                    $set($markdownPath, '', shouldCallUpdatedHooks: false);
                }

                Notification::make()->success()->title(__('File imported. Look it over, then save.'))->send();
            });
    }
}
