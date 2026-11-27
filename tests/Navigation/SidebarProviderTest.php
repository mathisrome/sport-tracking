<?php

declare(strict_types=1);

namespace App\Tests\Navigation;

use App\Entity\User;
use App\Navigation\SidebarItem;
use App\Navigation\SidebarProvider;
use App\Navigation\SidebarSection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class SidebarProviderTest extends KernelTestCase
{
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
        $sections = self::sectionsFor([$role]);

        self::assertSame($expected, array_map(static fn (SidebarSection $s): string => $s->key, $sections));
    }

    public function testFirstSectionIsOpenAndCurrentRouteIsActive(): void
    {
        [$training, $coaching] = self::sectionsFor([User::ROLE_COACH], 'app_coaching_dashboard');

        self::assertTrue($training->open, 'The first section is always open.');
        self::assertFalse($training->items[0]->active);
        self::assertTrue($coaching->open, 'The section holding the current page is open.');
        self::assertTrue($coaching->items[0]->active);
    }

    public function testOtherSectionsStayClosed(): void
    {
        [$training, $coaching] = self::sectionsFor([User::ROLE_COACH], 'app_home');

        self::assertTrue($training->open);
        self::assertTrue($training->items[0]->active);
        self::assertFalse($coaching->open);
    }

    public function testEveryItemPointsToAnExistingRoute(): void
    {
        $sections = self::sectionsFor([User::ROLE_COACH, User::ROLE_ADMIN]);
        $routes = self::getContainer()->get(RouterInterface::class)->getRouteCollection();

        self::assertCount(3, $sections);
        foreach ($sections as $section) {
            foreach ($section->items as $item) {
                self::assertInstanceOf(SidebarItem::class, $item);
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
    private static function sectionsFor(array $roles, ?string $route = null): array
    {
        self::bootKernel();
        $container = self::getContainer();

        $user = (new User())->setEmail('sidebar@sport-tracking.test')->setRoles($roles);
        $container->get(TokenStorageInterface::class)
            ->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        if (null !== $route) {
            $container->get(RequestStack::class)->push(new Request(attributes: ['_route' => $route]));
        }

        return $container->get(SidebarProvider::class)->getSections();
    }
}
