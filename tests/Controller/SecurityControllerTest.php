<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SecurityControllerTest extends WebTestCase
{
    private const string EMAIL = 'login-test@sport-tracking.test';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // The stateless "authenticate" CSRF token is validated against the Origin header.
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');

        $container = static::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $em->createQuery('DELETE FROM '.User::class.' u WHERE u.email = :email')
            ->setParameter('email', self::EMAIL)
            ->execute();

        $user = (new User())->setEmail(self::EMAIL)->setRoles([User::ROLE_COACH]);
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, UserFixtures::PASSWORD));
        $em->persist($user);
        $em->flush();
    }

    public function testLoginPageRendersLogin02BlockWithoutGithub(): void
    {
        $crawler = $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_username"][type="email"]');
        self::assertSelectorExists('form input[name="_password"][type="password"]');
        self::assertSelectorExists('form input[name="_csrf_token"]');
        self::assertSelectorExists('img[src*="login-gym"]');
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
        self::assertSelectorTextContains('h1', self::EMAIL);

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
