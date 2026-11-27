<?php

declare(strict_types=1);

namespace App\Navigation;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class SidebarItem
{
    /**
     * @param bool $active whether this item's route is the current page
     */
    public function __construct(
        public TranslatableInterface $title,
        public string $route,
        public bool $active = false,
    ) {
    }
}
