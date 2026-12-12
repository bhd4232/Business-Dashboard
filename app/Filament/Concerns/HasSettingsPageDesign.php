<?php

namespace App\Filament\Concerns;

/**
 * Opt a Settings/System page into the shared quiet-surface layer.
 *
 * The layer adds the warm section cards, labelled fields and save bar. Pages
 * that draw their own identity band also pass `hero: true` so the default
 * page heading is hidden and the band becomes the title.
 */
trait HasSettingsPageDesign
{
    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        $classes = [...parent::getPageClasses(), 'zz-set-page'];

        if ($this->settingsPageHasHero()) {
            $classes[] = 'zz-set-hero-page';
        }

        return $classes;
    }

    protected function settingsPageHasHero(): bool
    {
        return false;
    }
}
