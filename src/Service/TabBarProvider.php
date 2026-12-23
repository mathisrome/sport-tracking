<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\TabBarItem;
use App\Entity\User;
use App\Security\Voter\ExerciseVoter;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Builds the tab bar a phone shows at the bottom of every signed-in page (Apple HIG, Tab bars): the
 * top-level sections the current user may open, home first and their profile last, at most five. It is
 * the only navigation there: the sidebar (SidebarProvider) starts at 768 px, so what a tab doesn't hold
 * is reached from a page (the home cards, the coach dashboard's included, the profile's sign-out).
 * The admin dashboard has no way in there while it is a "coming soon" page.
 */
final readonly class TabBarProvider
{
    /** Apple HIG: a tab bar holds five tabs at most on an iPhone. */
    public const int MAX_TABS = 5;

    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
        private RequestStack $requestStack,
    ) {
    }

    /**
     * @return list<TabBarItem>
     */
    public function getTabs(): array
    {
        $currentRoute = $this->requestStack->getMainRequest()?->attributes->get('_route');
        $currentRoute = \is_string($currentRoute) ? $currentRoute : '';

        $tabs = [];
        foreach ($this->tabs() as $key => $tab) {
            if (null !== $tab['role'] && !$this->authorizationChecker->isGranted($tab['role'])) {
                continue;
            }

            $tabs[] = new TabBarItem($key, $tab['title'], $tab['route'], $tab['icon'], str_starts_with($currentRoute, $tab['prefix']));
        }

        // More sections than room (a coach, all the more if also the admin): the last ones before the profile go;
        // the home page's cards still link to them.
        if (\count($tabs) > self::MAX_TABS) {
            $tabs = [...\array_slice($tabs, 0, self::MAX_TABS - 1), $tabs[\count($tabs) - 1]];
        }

        return $tabs;
    }

    /**
     * Literal TranslatableMessage keys so that translation:extract / debug:translation see them.
     * A tab is active on every route its prefix starts (a list and its pages, the profile and its export).
     *
     * @return array<string, array{title: TranslatableMessage, route: string, prefix: string, icon: string, role: string|null}> the role or voter attribute a tab needs, null for every signed-in user
     */
    private function tabs(): array
    {
        return [
            'home' => ['title' => new TranslatableMessage('tab_bar.home'), 'route' => 'app_home', 'prefix' => 'app_home', 'icon' => 'lucide:house', 'role' => null],
            'programs' => ['title' => new TranslatableMessage('tab_bar.programs'), 'route' => 'app_program_index', 'prefix' => 'app_program_', 'icon' => 'lucide:calendar-range', 'role' => User::ROLE_ATHLETE],
            'athletes' => ['title' => new TranslatableMessage('tab_bar.athletes'), 'route' => 'app_coaching_athlete_index', 'prefix' => 'app_coaching_', 'icon' => 'lucide:users', 'role' => User::ROLE_COACH],
            'users' => ['title' => new TranslatableMessage('tab_bar.users'), 'route' => 'app_admin_user_index', 'prefix' => 'app_admin_', 'icon' => 'lucide:shield', 'role' => User::ROLE_ADMIN],
            'exercises' => ['title' => new TranslatableMessage('tab_bar.exercises'), 'route' => 'app_exercise_index', 'prefix' => 'app_exercise_', 'icon' => 'lucide:dumbbell', 'role' => ExerciseVoter::CREATE],
            // Last before the profile: a coach's five tabs leave it out, their home page links to it.
            'sessions' => ['title' => new TranslatableMessage('tab_bar.sessions'), 'route' => 'app_workout_session_index', 'prefix' => 'app_workout_session_', 'icon' => 'lucide:history', 'role' => User::ROLE_ATHLETE],
            'progress' => ['title' => new TranslatableMessage('tab_bar.progress'), 'route' => 'app_progress', 'prefix' => 'app_progress', 'icon' => 'lucide:chart-line', 'role' => User::ROLE_ATHLETE],
            'profile' => ['title' => new TranslatableMessage('tab_bar.profile'), 'route' => 'app_profile', 'prefix' => 'app_profile', 'icon' => 'lucide:circle-user', 'role' => null],
        ];
    }
}
