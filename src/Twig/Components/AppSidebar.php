<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Navigation\SidebarProvider;
use App\Navigation\SidebarSection;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Application sidebar (template: components/AppSidebar.html.twig); its entries come from SidebarProvider.
 */
#[AsTwigComponent]
final class AppSidebar
{
    public function __construct(
        private readonly SidebarProvider $sidebarProvider,
    ) {
    }

    /**
     * @return list<SidebarSection>
     */
    public function getSections(): array
    {
        return $this->sidebarProvider->getSections();
    }
}
