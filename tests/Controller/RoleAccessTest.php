<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Role hierarchy (ROLE_ADMIN inherits ROLE_COACH, which inherits ROLE_ATHLETE) as seen through the sidebar sections and route access.
 */
final class RoleAccessTest extends WebTestCase
{
    use CreatesFrenchClient;
    use CreatesUsers;

    private const array SECTIONS = ['training', 'coaching', 'admin'];

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function visibleSections(): iterable
    {
        yield 'athlete' => [User::ROLE_ATHLETE, ['training']];
        yield 'coach' => [User::ROLE_COACH, ['training', 'coaching']];
        yield 'admin' => [User::ROLE_ADMIN, ['training', 'coaching', 'admin']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('visibleSections')]
    public function testSidebarShowsOnlySectionsGrantedToTheRole(string $role, array $expected): void
    {
        $client = $this->loginAs($role);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        foreach (self::SECTIONS as $section) {
            $selector = \sprintf('[data-test="sidebar-section-%s"]', $section);
            \in_array($section, $expected, true)
                ? self::assertSelectorExists($selector)
                : self::assertSelectorNotExists($selector);
        }
    }

    public function testCoachSidebarLabelsAndLinks(): void
    {
        $client = $this->loginAs(User::ROLE_COACH);

        $client->request('GET', '/coaching');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="sidebar-section-training"]', 'Mon entraînement');
        self::assertSelectorExists('[data-test="sidebar-section-training"] a[href="/"]');
        self::assertSelectorTextContains('[data-test="sidebar-section-coaching"]', 'Coaching');
        self::assertSelectorTextContains('[data-test="sidebar-section-coaching"] [data-slot="sidebar-menu-sub-button"][data-active="true"]', 'Tableau de bord coach');
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function routeAccess(): iterable
    {
        foreach ([User::ROLE_ATHLETE, User::ROLE_COACH, User::ROLE_ADMIN] as $role) {
            yield $role.' /' => [$role, '/', 200];
        }
        yield 'athlete /coaching' => [User::ROLE_ATHLETE, '/coaching', 403];
        yield 'coach /coaching' => [User::ROLE_COACH, '/coaching', 200];
        yield 'admin /coaching' => [User::ROLE_ADMIN, '/coaching', 200];
        yield 'athlete /coaching/athletes' => [User::ROLE_ATHLETE, '/coaching/athletes', 403];
        yield 'coach /coaching/athletes' => [User::ROLE_COACH, '/coaching/athletes', 200];
        yield 'admin /coaching/athletes' => [User::ROLE_ADMIN, '/coaching/athletes', 200];
        yield 'athlete /admin' => [User::ROLE_ATHLETE, '/admin', 403];
        yield 'coach /admin' => [User::ROLE_COACH, '/admin', 403];
        yield 'admin /admin' => [User::ROLE_ADMIN, '/admin', 200];
    }

    #[DataProvider('routeAccess')]
    public function testRouteAccessByRole(string $role, string $path, int $status): void
    {
        $client = $this->loginAs($role);

        $client->request('GET', $path);

        self::assertResponseStatusCodeSame($status);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $client = self::createClient();

        foreach (['/', '/coaching', '/admin'] as $path) {
            $client->request('GET', $path);
            self::assertResponseRedirects('/login');
        }
    }

    private function loginAs(string $role): KernelBrowser
    {
        $client = self::createFrenchClient();
        $client->loginUser(self::createUser(strtolower($role).'@role-access.test', [$role]));

        return $client;
    }
}
