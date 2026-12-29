<?php

namespace App\Filament\Support;

use App\Support\AiModelCatalog;
use Closure;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Utilities\Get;

/**
 * A warning under a model-name field when the provider has switched that model off, or will soon.
 * It follows the form's current value, so it goes away as soon as another model is chosen.
 */
final class ModelEndCallout
{
    /**
     * @param  string  $field  the model field's state path, relative to where the callout is placed
     * @param  (Closure(Get): bool)|null  $when  the model field's own visibility, when it has one
     */
    public static function for(string $field, ?Closure $when = null): Callout
    {
        $notice = fn (Get $get): ?array => $when === null || $when($get) ? AiModelCatalog::notice($get($field)) : null;

        return Callout::make(fn (Get $get): string => ($notice($get)['retired'] ?? false)
            ? __('This model has been switched off')
            : __('This model will be switched off soon'))
            ->description(fn (Get $get): ?string => AiModelCatalog::message($get($field)))
            ->status(fn (Get $get): string => ($notice($get)['retired'] ?? false) ? 'danger' : 'warning')
            ->visible(fn (Get $get): bool => $notice($get) !== null)
            ->columnSpanFull();
    }
}
