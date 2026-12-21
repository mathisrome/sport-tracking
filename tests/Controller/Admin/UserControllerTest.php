<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use App\Enum\Role;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * §6.4 · The admin manages the users through HTTP: list with role and status, creation with a role
 * (UserForm Live Component, submitted through /_components the way the browser does), deactivation
 * and reactivation. A deactivated account cannot log in any more, and loses its open session.
 */
final class UserControllerTest extends WebTestCase
{
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private const string NEW_EMAIL = 'new@admin-users.test';

    private KernelBrowser $client;
    private User $admin;

    protected function setUp(): void
    {
        // The stateless "authenticate" CSRF token of the login form is validated against the Origin header.
        $this->client = self::createFrenchClient(['HTTP_ORIGIN' => 'http://localhost']);
        // Every account of this test class, so that a test lists only its own.
        self::getContainer()->get('doctrine.orm.entity_manager')
            ->createQuery('DELETE FROM '.User::class." u WHERE u.email LIKE '%@admin-users.test'")
            ->execute();
        $this->admin = self::createUser('admin@admin-users.test', [User::ROLE_ADMIN], firstName: 'Ada', lastName: 'Admin');
    }

    public function testAdminSeesTheUsersWithTheirRoleAndStatus(): void
    {
        $coach = self::createUser('coach@admin-users.test', [User::ROLE_COACH], firstName: 'Carl', lastName: 'Quillardet');
        $athlete = self::createUser('athlete@admin-users.test', [User::ROLE_ATHLETE]);
        $this->setActive($athlete, false);
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/admin/users');

        self::assertResponseIsSuccessful();
        $coachRow = $this->row($coach);
        self::assertSelectorTextContains($coachRow, 'Carl Quillardet');
        self::assertSelectorTextContains($coachRow, 'coach@admin-users.test');
        self::assertSelectorTextContains($coachRow, 'Coach');
        self::assertSelectorTextContains($coachRow.' [data-test="user-status"]', 'Actif');
        self::assertSelectorExists($coachRow.' [data-test="user-deactivate"]');
        $athleteRow = $this->row($athlete);
        self::assertSelectorTextContains($athleteRow, 'Sportif');
        self::assertSelectorTextContains($athleteRow.' [data-test="user-status"]', 'Désactivé');
        self::assertSelectorExists($athleteRow.' [data-test="user-activate"]');
        // No way to lock themselves out.
        self::assertSelectorTextContains($this->row($this->admin), 'Administrateur');
        self::assertSelectorNotExists($this->row($this->admin).' [data-test="user-deactivate"]');
        self::assertSelectorTextContains('[data-test="sidebar-section-admin"] [data-slot="sidebar-menu-sub-button"][data-active="true"]', 'Utilisateurs');
    }

    public function testListFilters(): void
    {
        $coach = self::createUser('coach@admin-users.test', [User::ROLE_COACH], firstName: 'Carl', lastName: 'Quillardet');
        $athlete = self::createUser('athlete@admin-users.test', [User::ROLE_ATHLETE], firstName: 'Sam', lastName: 'Martin');
        $inactive = self::createUser('inactive@admin-users.test', [User::ROLE_ATHLETE], firstName: 'Ines', lastName: 'Quillardet');
        $this->setActive($inactive, false);
        $this->client->loginUser($this->admin);
        // Restricted to this test's accounts: the test database holds others.
        $rows = fn (array $query): array => $this->rowIds($this->client->request('GET', '/admin/users?'.http_build_query($query + ['q' => '@admin-users.test'])));

        self::assertSame([$athlete->getId(), $inactive->getId()], $rows(['role' => Role::Athlete->value, 'status' => '']));
        self::assertSame([$coach->getId()], $rows(['role' => Role::Coach->value]));
        self::assertSame([$this->admin->getId()], $rows(['role' => Role::Admin->value]), 'An admin is not listed as a coach or an athlete.');
        self::assertSame([$inactive->getId()], $rows(['status' => 'inactive']));
        self::assertNotContains($inactive->getId(), $rows(['status' => 'active']));
        self::assertSame([$coach->getId(), $inactive->getId()], $rows(['q' => 'QUILLARDET']), 'Search in the names, case-insensitive.');
        self::assertSame([$athlete->getId()], $rows(['q' => 'athlete@admin']), 'Search in the email.');
        self::assertSame([], $rows(['q' => '100%_']), 'LIKE wildcards are escaped.');
        self::assertSelectorExists('[data-test="user-filters"] input[name="q"][value="100%_"]');

        $this->client->request('GET', '/admin/users?role=unknown&status=');
        self::assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{Role}>
     */
    public static function roles(): iterable
    {
        yield 'athlete' => [Role::Athlete];
        yield 'coach' => [Role::Coach];
        yield 'admin' => [Role::Admin];
    }

    #[DataProvider('roles')]
    public function testAdminCreatesAUserWithTheChosenRole(Role $role): void
    {
        $this->client->loginUser($this->admin);

        $this->submitNewUser($role);

        self::assertResponseRedirects('/admin/users');
        $user = $this->findUser(self::NEW_EMAIL);
        self::assertSame($role, $user?->getRole());
        self::assertTrue($user->isActive());
        self::assertSame('Nina Nouvelle', $user->getDisplayName());
    }

    public function testTheCreatedUserIsListedAndLogsInWithTheChosenPassword(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/users');
        $this->client->click($crawler->filter('[data-test="user-new"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('dialog [data-controller~="live"] form [name="user[role]"]', 'In a sheet over the list.');
        self::assertSelectorExists('[data-dialog-open-value="true"] dialog');
        self::assertSelectorExists($this->row($this->admin));

        $this->submitNewUser(Role::Coach);

        $user = $this->findUser(self::NEW_EMAIL);
        self::assertNotNull($user);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Utilisateur créé.');
        self::assertSelectorTextContains($this->row($user), 'Nina Nouvelle');

        // The new user logs in with the password the admin chose.
        $this->client->getCookieJar()->clear();
        $this->logIn(self::NEW_EMAIL, 'un-mot-de-passe');
        self::assertResponseRedirects('/');
    }

    public function testInvalidCreationShowsTheErrors(): void
    {
        self::createUser('taken@admin-users.test', [User::ROLE_ATHLETE]);
        $this->client->loginUser($this->admin);

        $this->userForm()->submitForm(['user' => [
            'firstName' => '',
            'lastName' => 'Nouvelle',
            'email' => 'taken@admin-users.test',
            'role' => Role::Coach->value,
            'plainPassword' => 'court',
        ]], 'save');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[name="user[firstName]"][aria-invalid="true"]');
        self::assertSelectorExists('[name="user[email]"][aria-invalid="true"]');
        self::assertSelectorExists('[name="user[plainPassword]"][aria-invalid="true"]');
        self::assertCount(1, self::getContainer()->get(UserRepository::class)->findBy(['email' => 'taken@admin-users.test']));
    }

    public function testADeactivatedUserCanNoLongerLogInUntilReactivated(): void
    {
        $coach = self::createUser('coach@admin-users.test', [User::ROLE_COACH]);
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/users');

        $this->client->submit($crawler->filter($this->row($coach).' form')->form());

        self::assertResponseRedirects('/admin/users');
        self::assertFalse($this->findUser('coach@admin-users.test')?->isActive());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Utilisateur désactivé.');
        self::assertSelectorTextContains($this->row($coach).' [data-test="user-status"]', 'Désactivé');

        // Login refused, even with the right password.
        $this->client->getCookieJar()->clear();
        $this->logIn('coach@admin-users.test', UserFixtures::PASSWORD);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#login-error', 'désactivé');

        // Reactivated: the login works again.
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/users');
        $this->client->submit($crawler->filter($this->row($coach).' form')->form());
        self::assertResponseRedirects('/admin/users');
        self::assertTrue($this->findUser('coach@admin-users.test')?->isActive());
        $this->client->getCookieJar()->clear();
        $this->logIn('coach@admin-users.test', UserFixtures::PASSWORD);
        self::assertResponseRedirects('/');
    }

    /**
     * docs/ux-guidelines.md, §3: create, cancel, deactivate and activate come back to the list with its
     * filters and order.
     */
    public function testTheFormAndTheStatusActionsComeBackToTheFilteredList(): void
    {
        $coach = self::createUser('coach@admin-users.test', [User::ROLE_COACH]);
        $query = 'q=admin-users.test&role=ROLE_COACH&sort=name&direction=desc';
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/users?'.$query);
        self::assertSame($query, $crawler->filter('[data-list-query]')->attr('data-list-query'), 'Read by the "New user" link (list_query_controller.js).');
        $this->client->submit($crawler->filter($this->row($coach).' form')->form());
        self::assertResponseRedirects('/admin/users?'.$query);
        self::assertFalse($this->findUser('coach@admin-users.test')?->isActive());

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Utilisateur désactivé.');
        $this->client->submit($crawler->filter($this->row($coach).' form')->form());
        self::assertResponseRedirects('/admin/users?'.$query);
        self::assertTrue($this->findUser('coach@admin-users.test')?->isActive());

        $crawler = $this->client->request('GET', '/admin/users/new?'.$query);
        self::assertSame('/admin/users?'.$query, $crawler->filter('[data-test="user-cancel"]')->attr('href'));
        self::assertSame('/admin/users?'.$query, $crawler->filter('[data-form-sheet-url-value]')->attr('data-form-sheet-url-value'), 'Closed: the same list.');
        $this->userForm(['q' => 'admin-users.test', 'role' => User::ROLE_COACH, 'sort' => 'name', 'direction' => 'desc'])
            ->submitForm(['user' => [
                'firstName' => 'Nina',
                'lastName' => 'Nouvelle',
                'email' => self::NEW_EMAIL,
                'role' => Role::Coach->value,
                'plainPassword' => 'un-mot-de-passe',
            ]], 'save');
        self::assertResponseRedirects('/admin/users?'.$query);
        self::assertNotNull($this->findUser(self::NEW_EMAIL));

        // Without the list's filters: back to the bare list.
        $crawler = $this->client->request('GET', '/admin/users/new');
        self::assertSame('/admin/users', $crawler->filter('[data-test="user-cancel"]')->attr('href'));
    }

    /**
     * A filter typed by hand that the list doesn't know is ignored, never a 404.
     */
    public function testAnInvalidFilterInTheUrlIsIgnored(): void
    {
        $coach = self::createUser('coach@admin-users.test', [User::ROLE_COACH]);
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/users/new?q=admin-users.test&role=bogus&status[]=x');
        self::assertResponseIsSuccessful();
        self::assertSame('/admin/users?q=admin-users.test', $crawler->filter('[data-test="user-cancel"]')->attr('href'));

        $form = $this->client->request('GET', '/admin/users')->filter($this->row($coach).' form')->form();
        $this->client->request('POST', $form->getUri().'?role=bogus&sort=nope', $form->getPhpValues());
        self::assertResponseRedirects('/admin/users');
        self::assertFalse($this->findUser('coach@admin-users.test')?->isActive());
    }

    public function testAUserDeactivatedWhileLoggedInIsLoggedOut(): void
    {
        $athlete = self::createUser('athlete@admin-users.test', [User::ROLE_ATHLETE]);
        $this->client->loginUser($athlete);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $this->setActive($athlete, false);
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login', message: 'The session is closed, not only this request.');
    }

    public function testTheAdminCannotDeactivateThemself(): void
    {
        $coach = self::createUser('coach@admin-users.test', [User::ROLE_COACH]);
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/users');
        // Every status form shares the token; the admin's own row has none.
        $token = $crawler->filter($this->row($coach).' form input[name="_token"]')->attr('value');

        $this->client->request('POST', \sprintf('/admin/users/%d/deactivate', $this->admin->getId()), ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->findUser('admin@admin-users.test')?->isActive());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonAdminRoles(): iterable
    {
        yield 'coach' => [User::ROLE_COACH];
        yield 'athlete' => [User::ROLE_ATHLETE];
    }

    #[DataProvider('nonAdminRoles')]
    public function testOnlyTheAdminManagesUsers(string $role): void
    {
        $user = self::createUser('other@admin-users.test', [$role]);
        $this->client->loginUser($user);

        foreach (['/admin/users', '/admin/users/new'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(403, $path);
        }
        $this->client->request('POST', \sprintf('/admin/users/%d/deactivate', $this->admin->getId()));
        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->findUser('admin@admin-users.test')?->isActive());

        $this->userForm()->response();
        self::assertResponseStatusCodeSame(403, 'The form component itself requires the admin role.');
    }

    /**
     * @param array<string, string> $listQuery
     */
    private function userForm(array $listQuery = []): TestLiveComponent
    {
        $component = $this->createLiveComponent('UserForm', ['listQuery' => $listQuery], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function submitNewUser(Role $role): void
    {
        $this->userForm()->submitForm(['user' => [
            'firstName' => 'Nina',
            'lastName' => 'Nouvelle',
            'email' => self::NEW_EMAIL,
            'role' => $role->value,
            'plainPassword' => 'un-mot-de-passe',
        ]], 'save');
    }

    private function logIn(string $email, string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => $email, '_password' => $password]);
    }

    /**
     * @return list<int> ids of the listed users, in order
     */
    private function rowIds(Crawler $crawler): array
    {
        return array_map(
            static fn (string $dataTest): int => (int) substr($dataTest, \strlen('user-row-')),
            $crawler->filter('[data-test^="user-row-"]')->extract(['data-test']),
        );
    }

    private function row(User $user): string
    {
        return \sprintf('[data-test="user-row-%d"]', $user->getId());
    }

    private function setActive(User $user, bool $active): void
    {
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->getRepository(User::class)->find($user->getId())?->setActive($active);
        $em->flush();
    }

    private function findUser(string $email): ?User
    {
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $em->clear();

        return $em->getRepository(User::class)->findOneBy(['email' => $email]);
    }
}
