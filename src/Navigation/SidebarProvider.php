<?php

declare(strict_types=1);

namespace App\Navigation;

use App\Entity\User;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Builds the application sidebar for the current user and page: one section per role
 * (role_hierarchy gives a coach the athlete section too), with the active item marked and
 * the first section plus the one holding the current page expanded.
 */
final readonly class SidebarProvider
{
    /** @var array<string, array{title: string, role: string, items: array<string, string>}> key => section (items: route => title) */
    private const array SECTIONS = [
        'training' => [
            'title' => 'Mon entraînement',
            'role' => User::ROLE_ATHLETE,
            'items' => ['app_home' => 'Tableau de bord'],
        ],
        'coaching' => [
            'title' => 'Coaching',
            'role' => User::ROLE_COACH,
            'items' => ['app_coaching_dashboard' => 'Tableau de bord coach'],
        ],
        'admin' => [
            'title' => 'Administration',
            'role' => User::ROLE_ADMIN,
            'items' => ['app_admin_dashboard' => 'Tableau de bord admin'],
        ],
    ];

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

        foreach (self::SECTIONS as $key => $section) {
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
}
