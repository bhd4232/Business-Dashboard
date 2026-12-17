<?php

namespace App\Filament\Resources\StorefrontSettings\Schemas;

use App\Models\StorefrontSetting;
use App\Support\CompanyMedia;
use App\Support\LogoPalette;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

/**
 * "Use colours from logo" on the Theme Color Palette section (storefront redesign, DESIGN.md §5.2): reads the
 * logo in the Branding section (light mode first, else dark mode), finds its main colours and puts them in the
 * primary / secondary / accent fields. It only fills the form; nothing is saved until the admin presses Save.
 */
final class LogoColoursAction
{
    public static function make(): Action
    {
        return Action::make('useLogoColours')
            ->label(__('Use colours from logo'))
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->action(function (Get $get, Set $set, ?StorefrontSetting $record): void {
                [$palette, $hasLogo] = self::paletteOf($get, $record);

                if ($palette === []) {
                    Notification::make()
                        ->title($hasLogo
                            ? __('No clear colours were found in the logo.')
                            : __('Upload a logo in Branding first.'))
                        ->warning()
                        ->send();

                    return;
                }

                $primary = LogoPalette::best($palette);

                $set('theme_palette_preset', 'custom');
                $set('theme_color', $primary);
                $set('theme_secondary_color', isset($palette[1]) ? LogoPalette::readable($palette[1]) : self::deepShade($primary));

                // With fewer than three logo colours the accent stays as it is.
                if (isset($palette[2])) {
                    $set('theme_accent_color', $palette[2]);
                }

                Notification::make()
                    ->title(__('Colours taken from the logo — press Save to keep them.'))
                    ->success()
                    ->send();
            });
    }

    /**
     * The logo in the form (a new upload or a stored path), light mode first, else the saved one.
     *
     * @return array{0: list<string>, 1: bool} the palette and whether there is a logo at all
     */
    protected static function paletteOf(Get $get, ?StorefrontSetting $record): array
    {
        $company = CompanyMedia::resolve($record, $get('company_id'));
        $candidates = [...Arr::wrap($get('logo')), ...Arr::wrap($get('logo_dark'))];

        if ($candidates === [] && $record !== null) {
            $candidates = array_filter([$record->logo, $record->logo_dark]);
        }

        foreach ($candidates as $file) {
            if (is_string($file) && str_starts_with($file, 'livewire-file:')) {
                $file = TemporaryUploadedFile::unserializeFromLivewireRequest($file);
            }

            if ($file instanceof TemporaryUploadedFile) {
                try {
                    return [LogoPalette::fromBinary((string) $file->get(), 3), true];
                } catch (Throwable) {
                    return [[], true];
                }
            }

            if (is_string($file) && filled($file)) {
                return [LogoPalette::forPublicFile($file, $company, 3), true];
            }
        }

        return [[], false];
    }

    /** A very dark tone of the primary colour, for the secondary (supporting surface) role. */
    protected static function deepShade(string $hex): string
    {
        $mix = fn (int $offset): int => (int) round(hexdec(substr($hex, $offset, 2)) * 0.25 + 0x11 * 0.75);

        return sprintf('#%02X%02X%02X', $mix(1), $mix(3), $mix(5));
    }
}
