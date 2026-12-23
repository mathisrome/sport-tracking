<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\SidebarItem;
use App\Dto\SidebarSection;
use App\Entity\User;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Builds the application sidebar for the current user and page: one section per role
 * (role_hierarchy gives a coach the athlete section too), with the active item marked. Every
 * section starts expanded: a coach's work is in the second one, and three short sections fit.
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

        foreach ($this->sections() as $key => $section) {
            if (!$this->authorizationChecker->isGranted($section['role'])) {
                continue;
            }

            $items = [];
            foreach ($section['items'] as $route => $item) {
                [$title, $prefix] = $item instanceof TranslatableMessage ? [$item, $route] : $item;
                $items[] = new SidebarItem($title, $route, \is_string($currentRoute) && ($route === $prefix ? $route === $currentRoute : str_starts_with($currentRoute, $prefix)));
            }

            $sections[] = new SidebarSection($key, $section['title'], $items, true);
        }

        return $sections;
    }

    /**
     * Literal TranslatableMessage keys so that translation:extract / debug:translation see them.
     *
     * An item is route => title, active on that route only; or route => [title, route prefix], active on
     * every route of the prefix (e.g. a list and its create / edit pages, the controller's route name prefix).
     *
     * @return array<string, array{title: TranslatableMessage, role: string, items: array<string, TranslatableMessage|array{TranslatableMessage, string}>}> key => section
     */
    private function sections(): array
    {
        return [
            'training' => [
                'title' => new TranslatableMessage('sidebar.section.training'),
                'role' => User::ROLE_ATHLETE,
                'items' => [
                    'app_home' => new TranslatableMessage('sidebar.item.home'),
                    'app_program_index' => [new TranslatableMessage('sidebar.item.programs'), 'app_program_'],
                    // Not on a session's page: a coach also opens their athletes' ones.
                    'app_workout_session_index' => new TranslatableMessage('sidebar.item.sessions'),
                    'app_progress' => new TranslatableMessage('sidebar.item.progress'),
                ],
            ],
            'coaching' => [
                'title' => new TranslatableMessage('sidebar.section.coaching'),
                'role' => User::ROLE_COACH,
                'items' => [
                    'app_coaching_dashboard' => new TranslatableMessage('sidebar.item.coaching_dashboard'),
                    'app_coaching_athlete_index' => [new TranslatableMessage('sidebar.item.athletes'), 'app_coaching_athlete_'],
                    'app_exercise_index' => [new TranslatableMessage('sidebar.item.exercises'), 'app_exercise_'],
                ],
            ],
            'admin' => [
                'title' => new TranslatableMessage('sidebar.section.admin'),
                'role' => User::ROLE_ADMIN,
                'items' => [
                    'app_admin_dashboard' => new TranslatableMessage('sidebar.item.admin_dashboard'),
                    'app_admin_user_index' => [new TranslatableMessage('sidebar.item.users'), 'app_admin_user_'],
                    'app_exercise_index' => [new TranslatableMessage('sidebar.item.global_exercises'), 'app_exercise_'],
                ],
            ],
        ];
    }
}
