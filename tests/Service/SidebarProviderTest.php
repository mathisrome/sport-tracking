<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\SidebarItem;
use App\Dto\SidebarSection;
use App\Entity\User;
use App\Service\SidebarProvider;
use App\Tests\Support\AuthenticatesAs;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;

final class SidebarProviderTest extends KernelTestCase
{
    use AuthenticatesAs;

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function sectionsByRole(): iterable
    {
        yield 'athlete' => [User::ROLE_ATHLETE, ['training']];
        yield 'coach inherits athlete' => [User::ROLE_COACH, ['training', 'coaching']];
        yield 'admin' => [User::ROLE_ADMIN, ['admin']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('sectionsByRole')]
    public function testSectionsAreFilteredByRole(string $role, array $expected): void
    {
        $sections = $this->sectionsFor([$role]);

        self::assertSame($expected, array_map(static fn (SidebarSection $s): string => $s->key, $sections));
    }

    public function testFirstSectionIsOpenAndCurrentRouteIsActive(): void
    {
        [$training, $coaching] = $this->sectionsFor([User::ROLE_COACH], 'app_coaching_dashboard');

        self::assertTrue($training->open, 'The first section is always open.');
        self::assertFalse($training->items[0]->active);
        self::assertTrue($coaching->open, 'The section holding the current page is open.');
        self::assertTrue($coaching->items[0]->active);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function exerciseLibrarySections(): iterable
    {
        yield 'coach' => [User::ROLE_COACH, 'coaching'];
        yield 'admin: the global library' => [User::ROLE_ADMIN, 'admin'];
    }

    #[DataProvider('exerciseLibrarySections')]
    public function testAListItemStaysActiveOnItsSubPages(string $role, string $sectionKey): void
    {
        foreach (['app_exercise_index', 'app_exercise_new', 'app_exercise_edit'] as $route) {
            $sections = array_filter($this->sectionsFor([$role], $route), static fn (SidebarSection $s): bool => $s->key === $sectionKey);
            self::assertCount(1, $sections, $route);
            $section = array_first($sections);
            $active = array_values(array_filter($section->items, static fn (SidebarItem $item): bool => $item->active));

            self::assertTrue($section->open, $route);
            self::assertCount(1, $active, $route);
            self::assertSame('app_exercise_index', $active[0]->route, $route);
        }
    }

    public function testTheHistoryIsActiveOnItsPageOnly(): void
    {
        $active = fn (string $route): array => array_values(array_map(
            static fn (SidebarItem $item): string => $item->route,
            array_filter($this->sectionsFor([User::ROLE_COACH], $route)[0]->items, static fn (SidebarItem $item): bool => $item->active),
        ));

        self::assertSame(['app_workout_session_index'], $active('app_workout_session_index'));
        self::assertSame([], $active('app_workout_session_recap'), 'A coach also opens their athletes\' sessions.');
    }

    public function testACoachSeesTheCoachingSectionOpenFromHome(): void
    {
        [$training, $coaching] = $this->sectionsFor([User::ROLE_COACH], 'app_home');

        self::assertTrue($training->open);
        self::assertTrue($training->items[0]->active);
        self::assertTrue($coaching->open, 'A coach\'s own work is one tap away, not in a closed section.');
    }

    public function testEveryItemPointsToAnExistingRoute(): void
    {
        $sections = $this->sectionsFor([User::ROLE_COACH, User::ROLE_ADMIN]);
        $routes = self::getContainer()->get(RouterInterface::class)->getRouteCollection();

        self::assertCount(3, $sections);
        foreach ($sections as $section) {
            foreach ($section->items as $item) {
                self::assertNotNull($routes->get($item->route), \sprintf('Unknown route "%s".', $item->route));
            }
        }
    }

    /**
     * Sections as seen by an in-memory user with $roles, optionally on page $route.
     *
     * @param list<string> $roles
     *
     * @return list<SidebarSection>
     */
    private function sectionsFor(array $roles, ?string $route = null): array
    {
        self::bootKernel();
        $container = self::getContainer();

        self::authenticateAs(new User()->setEmail('sidebar@sport-tracking.test')->setRoles($roles));

        if (null !== $route) {
            $container->get(RequestStack::class)->push(new Request(attributes: ['_route' => $route]));
        }

        return $container->get(SidebarProvider::class)->getSections();
    }
}
