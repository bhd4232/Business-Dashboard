<?php

namespace App\Support\Menu;

/** One entry of the admin sidebar and the tabs on its pages. */
final class MenuSection
{
    /**
     * @param  string  $label  translation key
     * @param  string|null  $group  translation key of the sidebar group; null for the entries outside a group
     * @param  list<MenuTab>  $tabs
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $icon,
        public readonly ?string $group,
        public readonly array $tabs,
    ) {}
}
