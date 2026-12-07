<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\SidebarSection;
use App\Service\SidebarProvider;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Application sidebar (template: components/AppSidebar.html.twig); its entries come from SidebarProvider.
 */
#[AsTwigComponent]
final readonly class AppSidebar
{
    public function __construct(
        private SidebarProvider $sidebarProvider,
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
