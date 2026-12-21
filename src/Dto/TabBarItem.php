<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * One tab of the phone's tab bar (App\Service\TabBarProvider).
 */
final readonly class TabBarItem
{
    /**
     * @param string $icon   a Lucide icon name (lucide:house)
     * @param bool   $active whether the current page belongs to this tab
     */
    public function __construct(
        public string $key,
        public TranslatableInterface $title,
        public string $route,
        public string $icon,
        public bool $active = false,
    ) {
    }
}
