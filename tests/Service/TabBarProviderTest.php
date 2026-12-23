<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\TabBarItem;
use App\Entity\User;
use App\Service\TabBarProvider;
use App\Tests\Support\AuthenticatesAs;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;

final class TabBarProviderTest extends KernelTestCase
{
    use AuthenticatesAs;

    /**
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function tabsByRole(): iterable
    {
        yield 'athlete' => [[User::ROLE_ATHLETE], ['home', 'programs', 'sessions', 'progress', 'profile']];
        // Seven sections for five tabs: the history and the progression go, their home page links to them.
        yield 'coach' => [[User::ROLE_COACH], ['home', 'programs', 'athletes', 'exercises', 'profile']];
        yield 'admin' => [[User::ROLE_ADMIN], ['home', 'users', 'exercises', 'profile']];
        // Seven sections: the profile stays last, the ones before it go (the home page links to them).
        yield 'coach and admin' => [[User::ROLE_COACH, User::ROLE_ADMIN], ['home', 'programs', 'athletes', 'users', 'profile']];
    }

    /**
     * @param list<string> $roles
     * @param list<string> $expected
     */
    #[DataProvider('tabsByRole')]
    public function testTabsFollowTheRolesAndFitAnIphone(array $roles, array $expected): void
    {
        $tabs = $this->tabsFor($roles);

        self::assertSame($expected, array_map(static fn (TabBarItem $tab): string => $tab->key, $tabs));
        self::assertLessThanOrEqual(TabBarProvider::MAX_TABS, \count($tabs));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function activeTabs(): iterable
    {
        yield 'home' => ['app_home', 'home'];
        yield 'a program' => ['app_program_edit', 'programs'];
        yield 'an athlete' => ['app_coaching_athlete_show', 'athletes'];
        yield 'the coach dashboard' => ['app_coaching_dashboard', 'athletes'];
        yield 'an exercise' => ['app_exercise_new', 'exercises'];
        yield 'the profile export' => ['app_profile_export', 'profile'];
    }

    #[DataProvider('activeTabs')]
    public function testTheTabOfTheCurrentPageIsActive(string $route, string $expected): void
    {
        $active = array_values(array_filter($this->tabsFor([User::ROLE_COACH], $route), static fn (TabBarItem $tab): bool => $tab->active));

        self::assertCount(1, $active);
        self::assertSame($expected, $active[0]->key);
    }

    public function testAnAthletesSessionIsInTheirSessions(): void
    {
        $active = array_values(array_filter($this->tabsFor([User::ROLE_ATHLETE], 'app_workout_session_recap'), static fn (TabBarItem $tab): bool => $tab->active));

        self::assertSame(['sessions'], array_map(static fn (TabBarItem $tab): string => $tab->key, $active));
    }

    public function testNoTabIsActiveForACoachOnASession(): void
    {
        self::assertSame([], array_filter($this->tabsFor([User::ROLE_COACH], 'app_workout_session_recap'), static fn (TabBarItem $tab): bool => $tab->active));
    }

    public function testEveryTabPointsToAnExistingRoute(): void
    {
        $routes = self::getContainer()->get(RouterInterface::class)->getRouteCollection();

        foreach ($this->tabsFor([User::ROLE_COACH, User::ROLE_ADMIN]) as $tab) {
            self::assertNotNull($routes->get($tab->route), \sprintf('Unknown route "%s".', $tab->route));
        }
    }

    /**
     * Tabs as seen by an in-memory user with $roles, optionally on page $route.
     *
     * @param list<string> $roles
     *
     * @return list<TabBarItem>
     */
    private function tabsFor(array $roles, ?string $route = null): array
    {
        self::bootKernel();
        $container = self::getContainer();

        self::authenticateAs(new User()->setEmail('tab-bar@sport-tracking.test')->setRoles($roles));

        if (null !== $route) {
            $container->get(RequestStack::class)->push(new Request(attributes: ['_route' => $route]));
        }

        return $container->get(TabBarProvider::class)->getTabs();
    }
}
