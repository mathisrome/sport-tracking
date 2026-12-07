<?php

declare(strict_types=1);

namespace App\Tests\Controller\Coaching;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\CoachAthleteStatus;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * C6 · My athletes through HTTP: list, invite by email (mail sent), invitation rules (§7), remove an
 * athlete, cancel an invitation, only on the coach's own links.
 */
final class AthleteControllerTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private const string COACH_EMAIL = 'coach@athlete-controller.test';
    private const string ATHLETE_EMAIL = 'athlete@athlete-controller.test';
    private const string INVITED_EMAIL = 'new-athlete@athlete-controller.test';

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;

    protected function setUp(): void
    {
        // The stateless "submit" CSRF token is validated against the Origin header.
        $this->client = self::createFrenchClient(['HTTP_ORIGIN' => 'http://localhost']);
        $this->coach = self::createUser(self::COACH_EMAIL, [User::ROLE_COACH], firstName: 'Camille', lastName: 'Coach');
        $this->athlete = self::createUser(self::ATHLETE_EMAIL, [User::ROLE_ATHLETE], firstName: 'Sacha', lastName: 'Sportif');
        self::createActiveLink($this->coach, $this->athlete);
    }

    public function testCoachSeesAthletesAndPendingInvitations(): void
    {
        $pending = self::createInvitation($this->coach, self::INVITED_EMAIL);
        $ended = self::persistLink(new CoachAthlete($this->coach, 'ended@athlete-controller.test')->end());
        $otherCoach = self::createUser('other-coach@athlete-controller.test', [User::ROLE_COACH]);
        $foreign = self::createInvitation($otherCoach, 'foreign@athlete-controller.test');

        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'Mes athlètes');
        self::assertSelectorTextContains('[data-test="sidebar-section-coaching"] [data-active="true"]', 'Mes athlètes');
        self::assertSelectorTextContains('[data-test="athlete-table"]', 'Sacha Sportif');
        self::assertSelectorTextContains('[data-test="athlete-table"]', self::ATHLETE_EMAIL);
        self::assertSelectorTextContains(\sprintf('[data-test="invitation-row-%d"]', $pending->getId()), self::INVITED_EMAIL);
        // The row button opens its own confirmation (ConfirmDialog wires the alert-dialog controller).
        self::assertSelectorExists(\sprintf('[data-test="invitation-row-%1$d"] [data-test="link-end"][commandfor="alert-dialog-end-link-%1$d"][data-action="click->alert-dialog#open"]', $pending->getId()));
        self::assertCount(0, $crawler->filter(\sprintf('[data-test="invitation-row-%d"]', $ended->getId())), 'An ended invitation is not listed.');
        self::assertCount(0, $crawler->filter(\sprintf('[data-test="invitation-row-%d"]', $foreign->getId())), "Another coach's invitation is not listed.");
    }

    public function testCoachInvitesAnEmailAndTheInviteeGetsALink(): void
    {
        $this->client->loginUser($this->coach);

        $this->invitationForm()->submitForm(['invitation' => ['email' => self::INVITED_EMAIL]], 'invite');

        self::assertResponseRedirects('/coaching/athletes');
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $email);
        self::assertEmailAddressContains($email, 'To', self::INVITED_EMAIL);
        self::assertEmailAddressContains($email, 'Reply-To', self::COACH_EMAIL);
        self::assertEmailHeaderSame($email, 'Subject', 'Camille Coach vous invite sur Sport Tracking');

        $link = self::links()->findOneBy(['coach' => $this->coach, 'invitedEmail' => self::INVITED_EMAIL]);
        self::assertNotNull($link);
        self::assertSame(CoachAthleteStatus::Pending, $link->getStatus());
        $url = new Crawler((string) $email->getHtmlBody())->filter('a')->first()->attr('href');
        self::assertSame('http://localhost/invitation/'.$link->getToken(), $url);
        self::assertEmailTextBodyContains($email, 'http://localhost/invitation/'.$link->getToken());

        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Invitation envoyée.');
        self::assertSelectorTextContains(\sprintf('[data-test="invitation-row-%d"]', $link->getId()), self::INVITED_EMAIL);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidInvitations(): iterable
    {
        yield 'blank' => ['', 'Cette valeur ne doit pas être vide.'];
        yield 'not an email' => ['not-an-email', 'Cette valeur n\'est pas une adresse e-mail valide.'];
        yield 'already coached, other case' => [strtoupper(self::ATHLETE_EMAIL), 'Vous suivez déjà ce sportif.'];
        yield 'own email' => [self::COACH_EMAIL, 'Vous ne pouvez pas être votre propre coach.'];
    }

    #[DataProvider('invalidInvitations')]
    public function testInvalidInvitationIsRefusedOnTheField(string $email, string $error): void
    {
        $this->client->loginUser($this->coach);

        $this->invitationForm()->submitForm(['invitation' => ['email' => $email]], 'invite');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="invitation-form"] [data-invalid="true"]', $error);
        self::assertQueuedEmailCount(0);
    }

    public function testAnEmailAlreadyInvitedCannotBeInvitedTwice(): void
    {
        self::createInvitation($this->coach, self::INVITED_EMAIL);
        $this->client->loginUser($this->coach);

        $this->invitationForm()->submitForm(['invitation' => ['email' => self::INVITED_EMAIL]], 'invite');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="invitation-form"]', 'Une invitation est déjà en attente pour cet email.');
    }

    public function testThePageEmbedsTheLiveInvitationForm(): void
    {
        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/coaching/athletes');

        self::assertSelectorExists('[data-controller~="live"] [data-test="invitation-form"][data-live-action-param="invite"] [name="invitation[email]"]');
    }

    public function testTheEmailIsCheckedAsSoonAsItChanges(): void
    {
        $this->client->loginUser($this->coach);
        $form = $this->invitationForm();

        // As the browser does on a field "change": the new value, and that field marked as validated.
        $form->submitForm(['invitation' => ['email' => self::ATHLETE_EMAIL], 'validatedFields' => ['invitation.email']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="invitation-form"] [data-invalid="true"]', 'Vous suivez déjà ce sportif.');

        $form->submitForm(['invitation' => ['email' => self::INVITED_EMAIL], 'validatedFields' => ['invitation.email']]);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="invitation-form"] [data-invalid="true"]');
        self::assertQueuedEmailCount(0, message: 'Nothing is sent before the invite action.');
        self::assertNull(self::links()->findOneBy(['invitedEmail' => self::INVITED_EMAIL]));
    }

    public function testOnlyACoachCanUseTheInvitationForm(): void
    {
        $this->client->loginUser($this->athlete);

        // Live Components are served by /_components, not by the page's controller.
        $this->invitationForm()->response();

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnAthleteCoachedByAnotherCoachCanStillBeInvited(): void
    {
        $otherCoach = self::createUser('other-coach@athlete-controller.test', [User::ROLE_COACH]);
        $this->client->loginUser($otherCoach);

        $this->invitationForm()->submitForm(['invitation' => ['email' => self::ATHLETE_EMAIL]], 'invite');

        // Accepting it is what gets refused while the athlete has a coach (InvitationControllerTest).
        self::assertResponseRedirects('/coaching/athletes');
        self::assertQueuedEmailCount(1);
    }

    public function testCoachRemovesAnAthlete(): void
    {
        $link = self::links()->findActiveForAthlete($this->athlete);
        self::assertNotNull($link);
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes');

        $this->client->submit($crawler->filter(\sprintf('[data-test="athlete-row-%d"] form', $link->getId()))->form());

        self::assertResponseRedirects('/coaching/athletes');
        $link = self::links()->find($link->getId());
        self::assertSame(CoachAthleteStatus::Ended, $link?->getStatus());
        self::assertNotNull($link->getEndedAt());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'L\'athlète a été retiré de votre liste.');
        self::assertSelectorTextContains('main', 'Vous ne suivez encore aucun athlète.');
    }

    public function testCoachCancelsAnInvitation(): void
    {
        $pending = self::createInvitation($this->coach, self::INVITED_EMAIL);
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes');

        $this->client->submit($crawler->filter(\sprintf('[data-test="invitation-row-%d"] form', $pending->getId()))->form());

        self::assertResponseRedirects('/coaching/athletes');
        self::assertSame(CoachAthleteStatus::Ended, self::links()->find($pending->getId())?->getStatus());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'L\'invitation a été annulée.');
        self::assertSelectorExists('[data-test="invitations-empty"]');
    }

    public function testCoachCannotEndAnotherCoachsLink(): void
    {
        $link = self::links()->findActiveForAthlete($this->athlete);
        self::assertNotNull($link);
        $otherCoach = self::createUser('other-coach@athlete-controller.test', [User::ROLE_COACH]);
        $this->client->loginUser($otherCoach);
        // A valid token for the other coach's session, read from one of their own forms: only the voter can refuse.
        self::createInvitation($otherCoach, 'token@athlete-controller.test');
        $token = $this->client->request('GET', '/coaching/athletes')->filter('form[action$="/end"] input[name="_token"]')->attr('value');

        $this->client->request('POST', \sprintf('/coaching/athletes/%d/end', $link->getId()), ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(CoachAthleteStatus::Active, self::links()->find($link->getId())?->getStatus());
    }

    public function testEndingRequiresAValidCsrfToken(): void
    {
        $link = self::links()->findActiveForAthlete($this->athlete);
        self::assertNotNull($link);
        $this->client->loginUser($this->coach);

        $this->client->request('POST', \sprintf('/coaching/athletes/%d/end', $link->getId()), ['_token' => 'forged']);

        // An invalid CSRF token is an authentication failure: the firewall sends back to the login.
        self::assertResponseRedirects('/login');
        self::assertSame(CoachAthleteStatus::Active, self::links()->find($link->getId())?->getStatus());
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
