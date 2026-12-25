<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * What counts as using the app, and so cancels the deletion of an inactive account.
 */
final class ActivityListenerTest extends WebTestCase
{
    use CreatesUsers;

    private const string EMAIL = 'athlete@activity-listener.test';

    private KernelBrowser $client;
    private User $user;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->user = self::createUser(self::EMAIL, [User::ROLE_ATHLETE])
            ->recordActivity(new \DateTimeImmutable('-2 years'))
            ->markInactivityWarned(new \DateTimeImmutable('-10 days'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    protected function tearDown(): void
    {
        self::deleteUser(self::EMAIL);
        parent::tearDown();
    }

    public function testTheLoginAloneCancelsTheDeletion(): void
    {
        $this->logIn(UserFixtures::PASSWORD);

        // Before the redirect is followed: the login itself is enough.
        $this->assertUsedToday();
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Your account is kept');
    }

    public function testAWrongPasswordChangesNothing(): void
    {
        $this->logIn('wrong-password');
        $this->client->followRedirect();

        self::assertNotNull($this->storedUser()->getInactivityWarnedAt());
    }

    public function testAPageOpenedInAnOldSessionCounts(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
        $this->assertUsedToday();
    }

    public function testAnOrdinaryLoginSaysNothing(): void
    {
        $user = $this->storedUser()->recordActivity(new \DateTimeImmutable('-2 days'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::assertNull($user->getInactivityWarnedAt());

        $this->logIn(UserFixtures::PASSWORD);
        $this->client->followRedirect();

        self::assertSelectorTextNotContains('body', 'Your account is kept');
    }

    private function logIn(string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['_username' => self::EMAIL, '_password' => $password]);
        self::assertResponseRedirects();
    }

    private function assertUsedToday(): void
    {
        $user = $this->storedUser();
        self::assertNull($user->getInactivityWarnedAt());
        self::assertGreaterThan(new \DateTimeImmutable('-1 hour'), $user->getLastActiveAt());
    }

    private function storedUser(): User
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(UserRepository::class)->findOneBy(['email' => self::EMAIL]) ?? self::fail('No account.');
    }
}
