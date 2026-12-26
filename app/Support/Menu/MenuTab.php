<?php

namespace App\Support\Menu;

/**
 * One tab of a menu section (a card on the Settings page): the pages it holds, in the order they are shown.
 *
 * A `more` tab is not drawn as its own tab; its pages sit in the section's "More" dropdown.
 */
final class MenuTab
{
    /**
     * @param  string  $label  translation key
     * @param  list<class-string>  $pages  pages and resources; ones hidden from the menu are listed too, so they highlight this tab
     */
    public function __construct(
        public readonly string $label,
        public readonly array $pages,
        public readonly bool $more = false,
        public readonly ?string $icon = null,
    ) {}
}
