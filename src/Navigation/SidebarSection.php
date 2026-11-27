<?php

declare(strict_types=1);

namespace App\Navigation;

final readonly class SidebarSection
{
    /**
     * @param string            $key  stable identifier (used for the data-test attribute)
     * @param list<SidebarItem> $items
     * @param bool              $open whether the collapsible section is expanded
     */
    public function __construct(
        public string $key,
        public string $title,
        public array $items,
        public bool $open = false,
    ) {
    }
}
