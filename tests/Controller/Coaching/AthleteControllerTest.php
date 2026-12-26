<?php

declare(strict_types=1);

namespace App\Tests\Controller\Coaching;

use App\Entity\CoachAthlete;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\CoachAthleteStatus;
use App\Repository\ProgramRepository;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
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
        self::assertSelectorTextContains(\sprintf('[data-test="invitation-row-%d"] [data-test="invitation-summary"]', $pending->getId()), 'Invité le');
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
        yield 'blank' => ['', 'Indiquez une adresse e-mail.'];
        yield 'not an email' => ['not-an-email', 'Cette adresse e-mail n\'est pas valide'];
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
        self::assertSelectorTextContains('[data-test="invitation-form"]', 'Une invitation est déjà en attente pour cette adresse e-mail.');
    }

    /**
     * docs/DESIGN.md, "Navigation by device": the short form opens in a sheet over the lists, at its own address.
     */
    public function testTheInvitationFormOpensInASheetOverTheLists(): void
    {
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes');
        self::assertSelectorNotExists('[data-test="invitation-form"]');

        $this->client->click($crawler->filter('[data-test="athlete-invite"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('main h1', 'Mes athlètes');
        self::assertSelectorExists('[data-form-sheet-url-value="/coaching/athletes"] [data-dialog-open-value="true"] dialog');
        self::assertSelectorExists('dialog [data-controller~="live"] [data-test="invitation-form"][data-live-action-param="invite"] [name="invitation[email]"]');
    }

    /**
     * docs/DESIGN.md, §3: invite, cancel and close come back to the list with its search and order.
     */
    public function testTheInvitationFormComesBackToTheSearchedList(): void
    {
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/coaching/athletes/invite?q=zoe&direction=desc&sort=bogus');
        self::assertResponseIsSuccessful();
        self::assertSame('/coaching/athletes?q=zoe&sort=name&direction=desc', $crawler->filter('[data-test="invitation-cancel"]')->attr('href'));
        self::assertSame('/coaching/athletes?q=zoe&sort=name&direction=desc', $crawler->filter('[data-form-sheet-url-value]')->attr('data-form-sheet-url-value'));

        $this->invitationForm(['q' => 'zoe', 'sort' => 'name', 'direction' => 'desc'])->submitForm(['invitation' => ['email' => self::INVITED_EMAIL]], 'invite');
        self::assertResponseRedirects('/coaching/athletes?q=zoe&sort=name&direction=desc');
    }

    public function testOnlyACoachOpensTheInvitationSheet(): void
    {
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', '/coaching/athletes/invite');

        self::assertResponseStatusCodeSame(403);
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

    public function testCoachSeesAnExpiredInvitationAndCanInviteAgain(): void
    {
        $expired = self::createExpiredInvitation($this->coach, strtoupper(self::INVITED_EMAIL));
        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/coaching/athletes');
        self::assertSelectorTextContains(\sprintf('[data-test="invitation-row-%d"] [data-test="invitation-summary"]', $expired->getId()), 'Expirée');

        $this->invitationForm()->submitForm(['invitation' => ['email' => self::INVITED_EMAIL]], 'invite');

        self::assertResponseRedirects('/coaching/athletes');
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $email);
        self::assertEmailTextBodyContains($email, 'Le lien est valable 7 jours.');
        self::assertEmailHtmlBodyContains($email, 'Le lien est valable 7 jours.');

        // The new invitation takes the place of the expired one.
        self::assertSame(CoachAthleteStatus::Ended, self::links()->find($expired->getId())?->getStatus());
        $this->client->followRedirect();
        self::assertSelectorCount(1, '[data-test^="invitation-row-"]');
        self::assertSelectorTextContains('[data-test="invitation-summary"]', 'Expire le');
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

    public function testCoachRemovesAnExpiredInvitation(): void
    {
        $expired = self::createExpiredInvitation($this->coach, self::INVITED_EMAIL);
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes');

        $this->client->submit($crawler->filter(\sprintf('[data-test="invitation-row-%d"] form', $expired->getId()))->form());

        self::assertResponseRedirects('/coaching/athletes');
        self::assertSame(CoachAthleteStatus::Ended, self::links()->find($expired->getId())?->getStatus());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'L\'invitation a été retirée de la liste.');
    }

    /**
     * docs/DESIGN.md, §3: removing an athlete or cancelling an invitation comes back to the list
     * with its search and order.
     */
    public function testEndingComesBackToTheSearchedList(): void
    {
        $link = self::links()->findActiveForAthlete($this->athlete);
        self::assertNotNull($link);
        $pending = self::createInvitation($this->coach, self::INVITED_EMAIL);
        $query = 'q=sacha&sort=email&direction=asc';
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/coaching/athletes?'.$query);
        self::assertSame($query, $crawler->filter('[data-list-query]')->attr('data-list-query'));
        // The invitations are outside the Live Component: list_query_controller.js adds the query on submit.
        $invitationForm = $crawler->filter(\sprintf('[data-test="invitation-row-%d"] form', $pending->getId()));
        self::assertSame('list-query', $invitationForm->attr('data-controller'));
        $this->client->request('POST', \sprintf('/coaching/athletes/%d/end?%s', $pending->getId(), $query), ['_token' => $invitationForm->filter('input[name="_token"]')->attr('value')]);
        self::assertResponseRedirects('/coaching/athletes?'.$query);
        self::assertSame(CoachAthleteStatus::Ended, self::links()->find($pending->getId())?->getStatus());

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'L\'invitation a été annulée.');
        $this->client->submit($crawler->filter(\sprintf('[data-test="athlete-row-%d"] form', $link->getId()))->form());
        self::assertResponseRedirects('/coaching/athletes?'.$query);
        self::assertSame(CoachAthleteStatus::Ended, self::links()->find($link->getId())?->getStatus());
    }

    /**
     * A filter typed by hand that the list doesn't know is ignored, never a 404.
     */
    public function testEndingIgnoresAnInvalidFilterInTheUrl(): void
    {
        $link = self::links()->findActiveForAthlete($this->athlete);
        self::assertNotNull($link);
        $this->client->loginUser($this->coach);

        $form = $this->client->request('GET', '/coaching/athletes')->filter(\sprintf('[data-test="athlete-row-%d"] form', $link->getId()))->form();
        $this->client->request('POST', $form->getUri().'?q=sacha&sort=bogus&direction[]=x', $form->getPhpValues());
        self::assertResponseRedirects('/coaching/athletes?q=sacha');
        self::assertSame(CoachAthleteStatus::Ended, self::links()->find($link->getId())?->getStatus());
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

    public function testTheAthleteRowOpensTheAthletePage(): void
    {
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes');

        $this->client->click($crawler->filter('[data-test="athlete-open"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSame('/coaching/athletes/'.$this->athlete->getId(), $this->client->getRequest()->getPathInfo());
    }

    public function testCoachSeesTheAthletePageWithTheirProgramsAndSessions(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $byCoach = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-01-05'));
        $day = $byCoach->addWeek()->publish()->addDay('Haut du corps');
        $byCoach->activate();
        $bySelf = new Program($this->athlete, $this->athlete, 'Mon cardio', new \DateTimeImmutable('2026-03-02'));
        $otherAthlete = self::createUser('other-athlete@athlete-controller.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $otherAthlete);
        $foreign = new Program($otherAthlete, $this->coach, 'Autre athlète', new \DateTimeImmutable('2026-01-05'));
        $session = WorkoutSession::start($day, 1, new \DateTimeImmutable('2026-01-06 18:00'));
        foreach ([$byCoach, $bySelf, $foreign, $session] as $entity) {
            $em->persist($entity);
        }
        $em->flush();

        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'Sacha Sportif');
        self::assertSelectorTextContains('[data-test="athlete-header"]', self::ATHLETE_EMAIL);
        self::assertSelectorTextContains('[data-test="sidebar-section-coaching"] [data-active="true"]', 'Mes athlètes');
        self::assertSelectorTextContains('[data-test="athlete-tab-programs"][aria-selected="true"]', 'Programmes');
        self::assertSelectorTextContains('[data-test="athlete-tab-sessions"]', 'Séances');

        // Programs tab: the programs the coach wrote for the athlete, not the athlete's own nor another athlete's.
        $programs = $crawler->filter('[data-test="athlete-programs"]');
        self::assertCount(1, $programs->filter(\sprintf('[data-test="program-row-%d"]', $byCoach->getId())));
        self::assertCount(0, $programs->filter(\sprintf('[data-test="program-row-%d"]', $bySelf->getId())));
        self::assertCount(0, $programs->filter(\sprintf('[data-test="program-row-%d"]', $foreign->getId())));
        self::assertCount(1, $programs->filter(\sprintf('[data-test="program-row-%d"] [data-test="program-duplicate"]', $byCoach->getId())));
        self::assertStringNotContainsString('Athlète', $programs->filter('thead')->text(), 'Every row is the athlete\'s: no Athlete column.');
        self::assertSame('/programs/new?athlete='.$this->athlete->getId(), $crawler->filter('[data-test="athlete-program-new"]')->attr('href'));

        // Sessions tab.
        $sessions = $crawler->filter('[data-test="athlete-sessions"]');
        self::assertStringContainsString('Haut du corps', $sessions->filter(\sprintf('[data-test="session-row-%d"]', $session->getId()))->text());
        self::assertStringContainsString('Force', $sessions->filter(\sprintf('[data-test="session-row-%d"]', $session->getId()))->text());
        self::assertSame('/sessions/'.$session->getId(), $sessions->filter('[data-test="session-open"]')->attr('href'));
    }

    public function testTheSessionsTabCanBeOpenedFromTheUrl(): void
    {
        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId().'?tab=sessions');

        self::assertSelectorExists('[data-test="athlete-tab-sessions"][aria-selected="true"]');
        self::assertSelectorTextContains('[data-test="athlete-sessions"]', 'Aucune séance sur vos programmes pour le moment.');

        // A filtered session list, reloaded, opens back on its tab.
        $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId().'?session_status=completed');
        self::assertSelectorExists('[data-test="athlete-tab-sessions"][aria-selected="true"]');
        self::assertSelectorTextContains('[data-test="athlete-sessions"]', 'Aucune séance ne correspond à ce filtre.');
    }

    public function testDuplicatingAProgramFromTheAthletePageGivesTheAthleteACopy(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-01-05'));
        $program->addWeek();
        $em->persist($program);
        $em->flush();
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId());

        $this->client->submit($crawler->filter(\sprintf('[data-test="program-row-%d"] [data-test="program-duplicate"]', $program->getId()))->closest('form')->form());

        self::assertResponseRedirects();
        $copy = self::getContainer()->get(ProgramRepository::class)->findOneBy(['name' => 'Force (copie)', 'athlete' => $this->athlete->getId()]);
        self::assertNotNull($copy);
        self::assertSame($this->coach->getId(), $copy->getAuthor()->getId());
    }

    public function testTheNewProgramFormStartsWithTheAthleteChosen(): void
    {
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/programs/new?athlete='.$this->athlete->getId());

        self::assertResponseIsSuccessful();
        self::assertSame((string) $this->athlete->getId(), $crawler->filter('[name="program[athlete]"] option[selected]')->attr('value'));
        self::assertSame('/coaching/athletes/'.$this->athlete->getId(), $crawler->filter('[data-test="program-cancel"]')->attr('href'));
        $back = $crawler->filter('main [data-test="program-back"]');
        self::assertSame('/coaching/athletes/'.$this->athlete->getId(), $back->attr('href'));
        self::assertSame($this->athlete->getDisplayName(), trim($back->text()));
    }

    public function testAProgramLeadsBackToWhereItWasOpened(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-01-05'));
        $em->persist($program);
        $em->flush();
        $id = $program->getId();
        $page = '/coaching/athletes/'.$this->athlete->getId();
        $from = '?athlete='.$this->athlete->getId();
        $this->client->loginUser($this->coach);

        // From the athlete's page, through the editor and back: still the athlete.
        $row = $this->client->request('GET', $page)->filter(\sprintf('[data-test="program-row-%d"]', $id));
        self::assertSame('/programs/'.$id.$from, $row->filter('[data-test="program-open"]')->attr('href'));
        self::assertSame('/programs/'.$id.'/edit'.$from, $row->filter('[data-test="program-edit"]')->attr('href'));
        $crawler = $this->client->request('GET', '/programs/'.$id.$from);
        self::assertSame($page, $crawler->filter('[data-test="program-back"]')->attr('href'));
        self::assertSame($this->athlete->getDisplayName(), trim($crawler->filter('[data-test="program-back"]')->text()));
        self::assertSame('/programs/'.$id.'/edit'.$from, $crawler->filter('[data-test="program-edit"]')->attr('href'));
        self::assertSame('/programs/'.$id.$from, $this->client->request('GET', '/programs/'.$id.'/edit'.$from)->filter('[data-test="program-view"]')->attr('href'));

        // From the list, its filters.
        $crawler = $this->client->request('GET', '/programs?q=for&status=draft');
        self::assertSame('/programs/'.$id.'?q=for&status=draft', $crawler->filter(\sprintf('[data-test="program-row-%d"] [data-test="program-open"]', $id))->attr('href'));
        $crawler = $this->client->request('GET', '/programs/'.$id.'?q=for&status=draft');
        self::assertSame('/programs?q=for&status=draft', $crawler->filter('[data-test="program-back"]')->attr('href'));

        // The athlete has no such page about themself.
        $this->client->loginUser($this->athlete);
        self::assertSame('/programs', $this->client->request('GET', '/programs/'.$id.$from)->filter('[data-test="program-back"]')->attr('href'));
    }

    public function testTheNewProgramFormIgnoresAnAthleteTheCoachDoesNotCoach(): void
    {
        $stranger = self::createUser('stranger@athlete-controller.test', [User::ROLE_ATHLETE]);
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/programs/new?athlete='.$stranger->getId());

        self::assertResponseIsSuccessful();
        self::assertSame((string) $this->coach->getId(), $crawler->filter('[name="program[athlete]"] option[selected]')->attr('value'), 'The coach themself, by default.');
        self::assertCount(0, $crawler->filter(\sprintf('[name="program[athlete]"] option[value="%d"]', $stranger->getId())));
        self::assertSame('/programs', $crawler->filter('[data-test="program-cancel"]')->attr('href'));
        $back = $crawler->filter('[data-test="program-back"]');
        self::assertSame('/programs', $back->attr('href'));
        self::assertStringNotContainsString($stranger->getDisplayName(), $back->text(), 'The name of an athlete who is not theirs stays unknown.');
    }

    public function testCoachMakesTheRpeMandatoryForOneAthlete(): void
    {
        $other = self::createUser('second@athlete-controller.test', [User::ROLE_ATHLETE]);
        $otherLink = self::createActiveLink($this->coach, $other);
        $link = $this->activeLinkOf($this->athlete);
        $this->client->loginUser($this->coach);
        $this->client->request('GET', \sprintf('/coaching/athletes/%d', $this->athlete->getId()));
        self::assertSelectorExists('[data-test="athlete-rpe-switch"]:not([checked])');

        $this->rpeSetting($link)->set('required', true)->call('save');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('[data-test="athlete-rpe-saved"]', 'Enregistré');
        self::assertTrue($this->activeLinkOf($this->athlete)->isRpeRequired());
        self::assertFalse($this->activeLinkOf($other)->isRpeRequired(), 'The other athletes are not concerned.');
        self::assertNotSame($link->getId(), $otherLink->getId());

        $this->client->request('GET', \sprintf('/coaching/athletes/%d', $this->athlete->getId()));
        self::assertSelectorExists('[data-test="athlete-rpe-switch"][checked]');
        $this->rpeSetting($this->activeLinkOf($this->athlete))->set('required', false)->call('save');
        self::assertFalse($this->activeLinkOf($this->athlete)->isRpeRequired());
    }

    public function testOnlyTheCurrentCoachChangesTheRpeSetting(): void
    {
        $link = $this->activeLinkOf($this->athlete);
        $otherCoach = self::createUser('other-coach@athlete-controller.test', [User::ROLE_COACH]);
        foreach ([$otherCoach, $this->athlete] as $user) {
            $this->client->loginUser($user);
            self::assertSame(403, $this->rpeSetting($link)->response()->getStatusCode());
        }

        // Their page is still open when the coaching ends.
        $this->client->loginUser($this->coach);
        $setting = $this->rpeSetting($link)->set('required', true);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $ended = self::links()->find($link->getId()) ?? self::fail('The link is gone.');
        $ended->end();
        $em->flush();
        $setting->call('save');
        self::assertResponseStatusCodeSame(403);
        self::assertFalse((self::links()->find($link->getId()) ?? self::fail('The link is gone.'))->isRpeRequired());
    }

    public function testACoachCannotOpenTheAthletePageOfAnotherCoach(): void
    {
        $otherCoach = self::createUser('other-coach@athlete-controller.test', [User::ROLE_COACH]);
        $this->client->loginUser($otherCoach);

        $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testAFormerCoachCannotOpenTheAthletePageAnyMore(): void
    {
        $link = self::links()->findActiveForAthlete($this->athlete);
        self::assertNotNull($link);
        self::persistLink($link->end());
        $this->client->loginUser($this->coach);

        $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnAthleteCannotOpenAnAthletePage(): void
    {
        $this->client->loginUser($this->athlete);

        $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testTheAthleteListsRefuseAnAthleteOfAnotherCoach(): void
    {
        $otherCoach = self::createUser('other-coach@athlete-controller.test', [User::ROLE_COACH]);
        $this->client->loginUser($otherCoach);

        // Live Components are served by /_components: they check the athlete themselves.
        foreach (['ProgramList', 'WorkoutSessionList'] as $name) {
            $component = $this->createLiveComponent($name, ['athlete' => $this->athlete], $this->client);
            $this->client->catchExceptions(true);
            $component->response();
            self::assertResponseStatusCodeSame(403, $name);
        }
    }

    /**
     * The InvitationForm Live Component of the logged-in coach, submitted the way the browser does.
     *
     * @param array<string, string> $listQuery
     */
    private function invitationForm(array $listQuery = []): TestLiveComponent
    {
        $component = $this->createLiveComponent('InvitationForm', ['listQuery' => $listQuery], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function activeLinkOf(User $athlete): CoachAthlete
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::links()->findOneBy(['athlete' => $athlete->getId(), 'status' => CoachAthleteStatus::Active]) ?? self::fail('No active link.');
    }

    private function rpeSetting(CoachAthlete $link): TestLiveComponent
    {
        $component = $this->createLiveComponent('AthleteRpeSetting', ['link' => $link], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }
}
