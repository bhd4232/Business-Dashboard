<?php

namespace App\Support;

use Closure;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Contracts\Support\Htmlable;

/**
 * An empty field says what to do, by the kind of field (owner, 2026-12-27:
 * "কাস্টমার সিলেক্ট করতে হবে", "প্রোডাক্ট যোগ করতে হবে"). Bangla only; English
 * keeps the framework's lines. A field with its own validationMessages() keeps those.
 */
final class FieldErrors
{
    private const RULES = ['required', 'required_if', 'required_unless', 'required_with', 'required_without'];

    /** @return array<string, Closure> */
    public static function messages(): array
    {
        return array_fill_keys(self::RULES, fn (Field $component): ?string => self::empty($component));
    }

    public static function empty(Field $field): ?string
    {
        if (app()->getLocale() !== 'bn') {
            return null;
        }

        $label = $field->getLabel();
        $label = $label instanceof Htmlable ? $label->toHtml() : (string) $label;

        // "How will it be delivered?" does not read as the thing to choose.
        if (str_ends_with(trim(strip_tags($label)), '?')) {
            return __('Choose an option for this question.');
        }

        return match (true) {
            // A product on an item line is added, not merely chosen.
            $field instanceof Select && $field->getName() === 'product_id' && str_contains($field->getStatePath(), '.items.') => __('Add :attribute.'),
            $field instanceof Select, $field instanceof Radio, $field instanceof CheckboxList, $field instanceof ToggleButtons,
            $field instanceof DateTimePicker, $field instanceof ColorPicker => __('Choose :attribute.'),
            $field instanceof FileUpload => __('Upload :attribute.'),
            $field instanceof Repeater, $field instanceof Builder, $field instanceof TagsInput, $field instanceof KeyValue => __('Add :attribute.'),
            $field instanceof TextInput, $field instanceof Textarea, $field instanceof RichEditor, $field instanceof MarkdownEditor => __('Enter :attribute.'),
            default => null,
        };
    }
}
