<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\TabBarItem;
use App\Service\TabBarProvider;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * The phone's tab bar (template: components/AppTabBar.html.twig); its tabs come from TabBarProvider.
 */
#[AsTwigComponent]
final readonly class AppTabBar
{
    public function __construct(
        private TabBarProvider $tabBarProvider,
    ) {
    }

    /**
     * @return list<TabBarItem>
     */
    public function getTabs(): array
    {
        return $this->tabBarProvider->getTabs();
    }
}
