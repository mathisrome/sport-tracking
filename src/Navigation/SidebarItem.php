<?php

declare(strict_types=1);

namespace App\Navigation;

final readonly class SidebarItem
{
    /**
     * @param bool $active whether this item's route is the current page
     */
    public function __construct(
        public string $title,
        public string $route,
        public bool $active = false,
    ) {
    }
}
