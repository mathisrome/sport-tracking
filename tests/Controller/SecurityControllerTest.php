<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SecurityControllerTest extends WebTestCase
{
    use CreatesFrenchClient;
    use CreatesUsers;

    private const string EMAIL = 'login-test@sport-tracking.test';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        // The stateless "authenticate" CSRF token is validated against the Origin header.
        $this->client = self::createFrenchClient(['HTTP_ORIGIN' => 'http://localhost']);

        self::createUser(self::EMAIL, [User::ROLE_COACH]);
    }

    public function testLoginPageRendersLogin02BlockWithoutGithub(): void
    {
        $crawler = $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_username"][type="email"]');
        self::assertSelectorExists('form input[name="_password"][type="password"]');
        self::assertSelectorExists('form input[name="_csrf_token"]');
        self::assertSelectorExists('img[src*="login-gym"]');
        self::assertSelectorNotExists('a[href="#"]', 'An account is created from an invitation: no link promises another way.');
        self::assertStringNotContainsStringIgnoringCase('github', $crawler->html());
    }

    public function testHomeRequiresAuthentication(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testLoginWithValidCredentialsThenLogout(): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', [
            '_username' => self::EMAIL,
            '_password' => UserFixtures::PASSWORD,
        ]);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="home-greeting"]', 'login-test');

        $this->client->submitForm('Se déconnecter');
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testLoginWithInvalidPasswordShowsError(): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', [
            '_username' => self::EMAIL,
            '_password' => 'wrong-password',
        ]);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('[role="alert"]#login-error');
        self::assertInputValueSame('_username', self::EMAIL);
        self::assertSelectorExists('input[name="_username"][aria-invalid="true"]');
    }
}
