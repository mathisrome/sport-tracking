<?php

declare(strict_types=1);

namespace App\Navigation;

use App\Entity\User;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Builds the application sidebar for the current user and page: one section per role
 * (role_hierarchy gives a coach the athlete section too), with the active item marked and
 * the first section plus the one holding the current page expanded.
 */
final readonly class SidebarProvider
{
    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
        private RequestStack $requestStack,
    ) {
    }

    /**
     * @return list<SidebarSection>
     */
    public function getSections(): array
    {
        $currentRoute = $this->requestStack->getMainRequest()?->attributes->get('_route');
        $sections = [];

        foreach (self::sections() as $key => $section) {
            if (!$this->authorizationChecker->isGranted($section['role'])) {
                continue;
            }

            $items = [];
            foreach ($section['items'] as $route => $title) {
                $items[] = new SidebarItem($title, $route, $route === $currentRoute);
            }

            $open = [] === $sections || array_any($items, static fn (SidebarItem $item): bool => $item->active);
            $sections[] = new SidebarSection($key, $section['title'], $items, $open);
        }

        return $sections;
    }

    /**
     * Literal TranslatableMessage keys so that translation:extract / debug:translation see them.
     *
     * @return array<string, array{title: TranslatableMessage, role: string, items: array<string, TranslatableMessage>}> key => section (items: route => title)
     */
    private static function sections(): array
    {
        return [
            'training' => [
                'title' => new TranslatableMessage('sidebar.section.training'),
                'role' => User::ROLE_ATHLETE,
                'items' => ['app_home' => new TranslatableMessage('sidebar.item.home')],
            ],
            'coaching' => [
                'title' => new TranslatableMessage('sidebar.section.coaching'),
                'role' => User::ROLE_COACH,
                'items' => ['app_coaching_dashboard' => new TranslatableMessage('sidebar.item.coaching_dashboard')],
            ],
            'admin' => [
                'title' => new TranslatableMessage('sidebar.section.admin'),
                'role' => User::ROLE_ADMIN,
                'items' => ['app_admin_dashboard' => new TranslatableMessage('sidebar.item.admin_dashboard')],
            ],
        ];
    }
}
