<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\CoachAthleteStatus;
use App\Enum\Locale;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * §6.1 · Accepting a coach's invitation, end to end: the coach invites from C6, the mail is
 * captured, its link is followed by someone without an account (sign up) or with one (log in), and
 * a second coach is refused while the athlete is coached.
 */
final class InvitationControllerTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private const string COACH_EMAIL = 'coach@invitation-controller.test';
    private const string ATHLETE_EMAIL = 'athlete@invitation-controller.test';
    private const string NEW_EMAIL = 'new@invitation-controller.test';

    private KernelBrowser $client;
    private User $coach;

    protected function setUp(): void
    {
        // The stateless "submit" / "authenticate" CSRF tokens are validated against the Origin header.
        $this->client = self::createFrenchClient(['HTTP_ORIGIN' => 'http://localhost']);
        self::deleteUser(self::NEW_EMAIL);
        $this->coach = self::createUser(self::COACH_EMAIL, [User::ROLE_COACH], firstName: 'Camille', lastName: 'Coach');
    }

    public function testNewcomerCreatesAnAccountFromTheMailAndAcceptsTheInvitation(): void
    {
        $url = $this->inviteFromMyAthletes(self::NEW_EMAIL);

        $this->client->getCookieJar()->clear();
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Camille Coach vous invite à rejoindre son suivi');

        $this->client->click($crawler->filter('[data-test="invitation-register"]')->link());
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('registration[email]', self::NEW_EMAIL);
        $this->client->submitForm('Créer mon compte et accepter', [
            'registration[firstName]' => 'Nina',
            'registration[lastName]' => 'Nouvelle',
            'registration[plainPassword][first]' => 'a-strong-password',
            'registration[plainPassword][second]' => 'a-strong-password',
        ]);

        self::assertResponseRedirects('/');
        // A new account is first asked about its health data (HealthDataController).
        $this->client->followRedirect();
        self::assertResponseRedirects('/health-data');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Invitation acceptée');

        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => self::NEW_EMAIL]);
        self::assertNotNull($user);
        self::assertSame([User::ROLE_ATHLETE, 'ROLE_USER'], $user->getRoles());
        self::assertSame('Nina Nouvelle', $user->getDisplayName());
        self::assertSame(Locale::Fr, $user->getLocale());
        $link = self::links()->findActiveForAthlete($user);
        self::assertSame($this->coach->getId(), $link?->getCoach()->getId());

        // The link is single use.
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Invitation introuvable');
    }

    public function testRegistrationRefusesAnEmailThatAlreadyHasAnAccount(): void
    {
        self::createUser(self::ATHLETE_EMAIL, [User::ROLE_ATHLETE]);
        $link = self::createInvitation($this->coach, self::ATHLETE_EMAIL);

        $this->client->request('GET', '/invitation/'.$link->getToken().'/register');
        self::assertSelectorExists(\sprintf('[data-test="privacy-link"][href="/privacy?invitation=%s"]', $link->getToken()));
        $this->client->submitForm('Créer mon compte et accepter', [
            'registration[firstName]' => 'Sacha',
            'registration[lastName]' => 'Sportif',
            'registration[plainPassword][first]' => 'a-strong-password',
            'registration[plainPassword][second]' => 'a-strong-password',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="registration-form"]', 'Un compte existe déjà avec cette adresse e-mail');
        self::assertSame(CoachAthleteStatus::Pending, self::links()->find($link->getId())?->getStatus());
    }

    public function testMemberLogsInFromTheMailAndAcceptsTheInvitation(): void
    {
        $athlete = self::createUser(self::ATHLETE_EMAIL, [User::ROLE_ATHLETE]);
        $url = $this->inviteFromMyAthletes(self::ATHLETE_EMAIL);

        $this->client->getCookieJar()->clear();
        $crawler = $this->client->request('GET', $url);
        $this->client->click($crawler->filter('[data-test="invitation-login"]')->link());
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        $this->client->submitForm('Se connecter', [
            '_username' => self::ATHLETE_EMAIL,
            '_password' => UserFixtures::PASSWORD,
        ]);

        // Back to the invitation, now logged in.
        self::assertResponseRedirects($url);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="invitation"]', 'Connecté en tant que '.self::ATHLETE_EMAIL);
        $this->client->submitForm('Accepter l\'invitation');

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Invitation acceptée');
        self::assertSame($this->coach->getId(), $this->activeCoachIdOf($athlete));
    }

    public function testAnAthleteAlreadyCoachedCannotAcceptASecondInvitation(): void
    {
        $athlete = self::createUser(self::ATHLETE_EMAIL, [User::ROLE_ATHLETE]);
        $firstCoach = self::createUser('first-coach@invitation-controller.test', [User::ROLE_COACH]);
        self::createActiveLink($firstCoach, $athlete);
        $second = self::createInvitation($this->coach, self::ATHLETE_EMAIL);

        $this->client->loginUser($athlete);
        $this->client->request('GET', '/invitation/'.$second->getToken());
        $this->client->submitForm('Accepter l\'invitation');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="invitation-error"]', 'Ce sportif est déjà suivi par un coach.');
        self::assertSame(CoachAthleteStatus::Pending, self::links()->find($second->getId())?->getStatus());
        self::assertSame($firstCoach->getId(), $this->activeCoachIdOf($athlete));
    }

    public function testACoachCannotAcceptTheirOwnInvitation(): void
    {
        $link = self::createInvitation($this->coach, 'someone@invitation-controller.test');

        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/invitation/'.$link->getToken());
        $this->client->submitForm('Accepter l\'invitation');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="invitation-error"]', 'Vous ne pouvez pas être votre propre coach.');
    }

    public function testAnAdminAccountCannotAcceptAnInvitation(): void
    {
        $admin = self::createUser('admin@invitation-controller.test', [User::ROLE_ADMIN]);
        $link = self::createInvitation($this->coach, 'admin@invitation-controller.test');

        $this->client->loginUser($admin);
        $this->client->request('GET', '/invitation/'.$link->getToken());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="invitation-not-athlete"]');
        self::assertSelectorNotExists('[data-test="invitation-accept"]');
    }

    public function testAcceptingRequiresAValidCsrfToken(): void
    {
        $athlete = self::createUser(self::ATHLETE_EMAIL, [User::ROLE_ATHLETE]);
        $link = self::createInvitation($this->coach, self::ATHLETE_EMAIL);

        $this->client->loginUser($athlete);
        $this->client->request('POST', '/invitation/'.$link->getToken().'/accept', ['_token' => 'forged']);

        // An invalid CSRF token is an authentication failure: the firewall sends back to the login.
        self::assertResponseRedirects('/login');
        self::assertSame(CoachAthleteStatus::Pending, self::links()->find($link->getId())?->getStatus());
    }

    public function testACancelledOrUnknownInvitationShowsAnInvalidLinkPage(): void
    {
        $cancelled = self::persistLink(new CoachAthlete($this->coach, self::NEW_EMAIL)->end());

        foreach ([$cancelled->getToken(), str_repeat('0', 64)] as $token) {
            foreach (['', '/register', '/login'] as $suffix) {
                $this->client->request('GET', '/invitation/'.$token.$suffix);
                self::assertResponseStatusCodeSame(404);
                self::assertSelectorExists('[data-test="invitation-invalid"]');
            }
        }
    }

    public function testAnExpiredInvitationCanNeitherBeOpenedNorAccepted(): void
    {
        $athlete = self::createUser(self::ATHLETE_EMAIL, [User::ROLE_ATHLETE]);
        $token = self::createExpiredInvitation($this->coach, self::ATHLETE_EMAIL)->getToken();
        $valid = self::createInvitation($this->coach, self::ATHLETE_EMAIL);

        foreach (['', '/register', '/login'] as $suffix) {
            $this->client->request('GET', '/invitation/'.$token.$suffix);
            self::assertResponseStatusCodeSame(404);
            self::assertSelectorTextContains('[data-test="invitation-invalid"]', 'l\'invitation a expiré');
        }

        // The page was opened before the expiry (its CSRF token is valid), the button pressed after.
        $this->client->loginUser($athlete);
        $crawler = $this->client->request('GET', '/invitation/'.$valid->getToken());
        $csrfToken = $crawler->filter('input[name="_token"]')->last()->attr('value');
        $this->client->request('POST', '/invitation/'.$token.'/accept', ['_token' => $csrfToken]);

        self::assertResponseStatusCodeSame(404);
        self::assertNull($this->activeCoachIdOf($athlete));
    }

    public function testAnInvitationStillWorksJustBeforeItExpires(): void
    {
        $sentAt = new \DateTimeImmutable(\sprintf('-%d days +1 minute', CoachAthlete::INVITATION_DAYS));
        $link = self::persistLink(new CoachAthlete($this->coach, self::NEW_EMAIL, $sentAt));

        $this->client->request('GET', '/invitation/'.$link->getToken());

        self::assertResponseIsSuccessful();
    }

    /**
     * The coach sends the invitation from C6 · My athletes; returns the link of the captured mail.
     */
    private function inviteFromMyAthletes(string $email): string
    {
        $this->client->loginUser($this->coach);
        $this->invitationForm()->submitForm(['invitation' => ['email' => $email]], 'invite');
        self::assertResponseRedirects('/coaching/athletes');

        self::assertQueuedEmailCount(1);
        $message = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $message);
        self::assertEmailAddressContains($message, 'To', $email);

        return (string) new Crawler((string) $message->getHtmlBody())->filter('a')->first()->attr('href');
    }

    /**
     * By id: requests reboot the kernel, so the entities loaded here are not the test's instances.
     */
    private function activeCoachIdOf(User $athlete): ?int
    {
        $athlete = self::getContainer()->get(UserRepository::class)->find($athlete->getId());
        self::assertNotNull($athlete);

        return self::links()->findActiveForAthlete($athlete)?->getCoach()->getId();
    }

    /**
     * The InvitationForm Live Component of the logged-in coach, submitted the way the browser does.
     */
    private function invitationForm(): TestLiveComponent
    {
        $component = $this->createLiveComponent('InvitationForm', client: $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }
}
