<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\ProgramStatus;
use App\Repository\ProgramRepository;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * C3 · Creating a program and organising its days through HTTP, for a coach (for an athlete or
 * themself) and an athlete on their own (quota of one program, archived ones included). The forms
 * are Live Components (ProgramForm, ProgramDays), submitted through their own
 * requests (/_components) the way the browser does.
 */
final class ProgramControllerTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        $this->coach = self::createUser('coach@program-controller.test', [User::ROLE_COACH], firstName: 'Camille', lastName: 'Coach');
        $this->athlete = self::createUser('athlete@program-controller.test', [User::ROLE_ATHLETE], firstName: 'Alex', lastName: 'Athlete');
        self::createActiveLink($this->coach, $this->athlete);
    }

    public function testCoachCreatesAProgramForAnAthleteAndOrganisesItsDays(): void
    {
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/programs');
        self::assertResponseIsSuccessful();
        $this->client->click($crawler->filter('[data-test="program-new"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('select[name="program[athlete]"]', 'Moi-même (Camille Coach)');
        self::assertSelectorTextContains('select[name="program[athlete]"]', 'Alex Athlete');

        $this->programForm()->submitForm(['program' => [
            'name' => 'Hypertrophie',
            'athlete' => (string) $this->athlete->getId(),
            'goal' => 'Prendre du muscle',
            'startDate' => '2026-12-07',
            'plannedWeeks' => '6',
        ]], 'save');

        $program = $this->findProgram($this->coach, 'Hypertrophie');
        self::assertNotNull($program);
        self::assertResponseRedirects('/programs/'.$program->getId());
        self::assertSame($this->athlete->getId(), $program->getAthlete()->getId());
        self::assertSame($this->coach->getId(), $program->getAuthor()->getId());
        self::assertSame(ProgramStatus::Draft, $program->getStatus());
        self::assertSame('Prendre du muscle', $program->getGoal());
        self::assertSame('2026-12-07', $program->getStartDate()->format('Y-m-d'));
        self::assertSame(6, $program->getPlannedWeeks());
        self::assertSame([1], $program->getWeeks()->map(static fn (ProgramWeek $week): int => $week->getNumber())->getValues(), 'Week 1 is created with the program.');

        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Programme créé.');
        self::assertSelectorTextContains('[data-test="program-name"]', 'Hypertrophie');
        // One week: a plain line, no selector to click (adding weeks is #16).
        self::assertSelectorTextContains('[data-test="program-weeks"]', 'Semaine 1');
        self::assertSelectorTextContains('[data-test="week-status"]', 'Brouillon');
        self::assertSelectorNotExists('[data-test="program-weeks"] a');
        // No day yet: the general information is open; the first day folds it.
        self::assertSelectorExists('[data-test="program-general"][data-collapsible-open-value="true"]');
        self::assertSelectorExists('[data-test="program-form"]');

        // Days: add three, rename them, reorder, duplicate one.
        $week = $this->week($program);
        $days = $this->daysComponent($week);
        $days->call('add');
        $this->assertComponentDispatchBrowserEvent($days, 'program:first-day');
        $days->call('add');
        $this->assertComponentNotDispatchBrowserEvent($days, 'program:first-day');
        $days->call('add');
        self::assertSame(['Jour 1', 'Jour 2', 'Jour 3'], $this->dayNames($program));

        [$first, $second, $third] = $this->week($program)->getOrderedDays();
        // The last added day is selected; its tab shows, the form edits it.
        self::assertSelectorExists(\sprintf('[data-test="day-tab-%d"][aria-selected="true"]', $third->getId()));
        $days = $this->daysComponent($this->week($program));
        self::assertCount(1, $days->render()->crawler()->filter(\sprintf('[data-test="day-tab-%d"][aria-selected="true"]', $first->getId())), 'The first day by default.');
        $days->submitForm(['program_day' => ['name' => 'Full Body / Upper', 'suggestedWeekday' => '1']], 'save');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="day-saved"]', 'Enregistré');
        $days->call('select', ['day' => $second->getId()]);
        self::assertSelectorExists(\sprintf('[data-test="day-tab-%d"][aria-selected="true"]', $second->getId()));
        $days->submitForm(['program_day' => ['name' => 'Lower']], 'save');
        $days->call('select', ['day' => $third->getId()]);
        $days->submitForm(['program_day' => ['name' => 'Arms']], 'save');
        self::assertSame(['Full Body / Upper', 'Lower', 'Arms'], $this->dayNames($program));
        self::assertSelectorTextContains(\sprintf('[data-test="day-tab-%d"]', $first->getId()), 'Full Body / Upper');

        // A blank name is refused on its field, and not saved.
        $days->submitForm(['program_day' => ['name' => '']], 'save');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#program_day_name[aria-invalid="true"]');
        self::assertSelectorTextContains('[data-test="day-unsaved"]', 'Non enregistré');
        self::assertSame(['Full Body / Upper', 'Lower', 'Arms'], $this->dayNames($program));

        $days = $this->daysComponent($this->week($program));
        $days->call('move', ['day' => $third->getId(), 'offset' => -1]);
        self::assertSame(['Full Body / Upper', 'Arms', 'Lower'], $this->dayNames($program));
        // The form follows the selected day, wherever it moved.
        $days->call('select', ['day' => $third->getId()]);
        self::assertSelectorExists('input[name="program_day[name]"][value="Arms"]');
        $days->submitForm(['program_day' => ['name' => 'Bras']], 'save');
        self::assertSame(['Full Body / Upper', 'Bras', 'Lower'], $this->dayNames($program));

        $days->call('duplicate', ['day' => $first->getId()]);
        self::assertSame(['Full Body / Upper', 'Full Body / Upper', 'Bras', 'Lower'], $this->dayNames($program));
        self::assertSame([1, 1, null, null], array_map(static fn (ProgramDay $day): ?int => $day->getSuggestedWeekday(), $this->week($program)->getOrderedDays()));
        $copy = $this->week($program)->getOrderedDays()[1];
        self::assertSelectorExists(\sprintf('[data-test="day-tab-%d"][aria-selected="true"]', $copy->getId()), 'The copy is selected.');

        // Removing is confirmed first (a dialog), then selects the neighbour, not day 1: the last day's
        // removal selects the one before it…
        self::assertSelectorTextContains('[data-test="program-days"]', 'Supprimer « Full Body / Upper » ?');
        $days->call('remove', ['day' => $second->getId()]);
        self::assertSame(['Full Body / Upper', 'Full Body / Upper', 'Bras'], $this->dayNames($program));
        self::assertSame([1, 2, 3], array_map(static fn (ProgramDay $day): int => $day->getPosition(), $this->week($program)->getOrderedDays()));
        self::assertSelectorExists(\sprintf('[data-test="day-tab-%d"][aria-selected="true"]', $third->getId()));
        // …and a middle day's, the one that takes its place.
        $days->call('remove', ['day' => $copy->getId()]);
        self::assertSame(['Full Body / Upper', 'Bras'], $this->dayNames($program));
        self::assertSelectorExists(\sprintf('[data-test="day-tab-%d"][aria-selected="true"]', $third->getId()));
    }

    public function testAWeekHasAtMostSevenDays(): void
    {
        $this->client->loginUser($this->coach);
        $program = $this->createProgram($this->coach, $this->coach);
        $days = $this->daysComponent($this->week($program));

        for ($i = 0; $i < 8; ++$i) {
            $days->call('add');
        }

        self::assertCount(7, $this->dayNames($program));
        self::assertStringContainsString('7/7 jours · maximum atteint', $days->render()->toString());
        self::assertCount(0, $days->render()->crawler()->filter('[data-test="day-add"]'), 'No "add" button once full: the counter says why.');
    }

    public function testCoachCreatesAProgramForThemself(): void
    {
        $this->client->loginUser($this->coach);

        $this->programForm()->submitForm(['program' => [
            'name' => 'Mon split',
            'startDate' => '2026-12-07',
            'plannedWeeks' => '4',
        ]], 'save');

        $program = $this->findProgram($this->coach, 'Mon split');
        self::assertNotNull($program);
        self::assertSame($this->coach->getId(), $program->getAthlete()->getId(), 'The coach is the athlete by default.');
        self::assertCount(1, $program->getWeeks());

        // No limit for a coach writing for themself.
        $this->client->request('GET', '/programs/new');
        self::assertResponseIsSuccessful();
    }

    public function testAnAthleteOnTheirOwnWritesOneProgramOnly(): void
    {
        $autonomous = self::createUser('autonomous@program-controller.test', [User::ROLE_ATHLETE]);
        $this->client->loginUser($autonomous);

        $this->client->request('GET', '/programs/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name="program[athlete]"]', 'An athlete writes for themself.');
        $this->programForm()->submitForm(['program' => [
            'name' => 'Mon programme',
            'startDate' => '2026-12-07',
            'plannedWeeks' => '8',
        ]], 'save');
        $program = $this->findProgram($autonomous, 'Mon programme');
        self::assertNotNull($program);
        self::assertSame($autonomous->getId(), $program->getAthlete()->getId());
        self::assertCount(1, $program->getWeeks());

        $this->assertASecondProgramIsRefused($autonomous);

        // Archiving ("deleting") the first one frees nothing.
        $crawler = $this->client->request('GET', '/programs');
        $this->client->submit($crawler->filter(\sprintf('form[action="/programs/%d/archive"]', $program->getId()))->form());
        self::assertResponseRedirects('/programs');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Programme archivé.');
        self::assertSame(ProgramStatus::Archived, $this->reload($program)->getStatus());

        $this->assertASecondProgramIsRefused($autonomous);
    }

    public function testProgramsWrittenByTheCoachDoNotCountInTheAthletesQuota(): void
    {
        $this->createProgram($this->athlete, $this->coach);
        $this->client->loginUser($this->athlete);

        $crawler = $this->client->request('GET', '/programs');
        self::assertSelectorExists('[data-test="program-new"]');
        self::assertSelectorTextContains('[data-test="program-table"]', 'Camille Coach');
        // The whole row opens the program; its button says what the athlete may do there.
        self::assertSelectorTextContains('[data-test="program-open-button"]', 'Voir');
        self::assertCount(0, $crawler->filter('[data-test="program-archive"]'), 'The athlete does not archive their coach’s program.');
    }

    public function testOnlyTheAuthorEditsAProgram(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $week = $this->week($program);
        $day = $week->addDay('Upper');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->athlete);

        $this->client->request('GET', '/programs/'.$program->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="program-form"]');
        self::assertSelectorExists('[data-test="program-summary"]');
        self::assertSelectorTextContains('[data-test="day-tabs"]', 'Upper');
        self::assertSelectorNotExists('[data-test="day-add"]');
        self::assertSelectorNotExists('[data-test="program-archive"]');

        $this->programForm($program)->submitForm(['program' => ['name' => 'Piraté']], 'save');
        self::assertResponseStatusCodeSame(403);
        $this->daysComponent($week)->call('add');
        self::assertResponseStatusCodeSame(403);
        $this->daysComponent($week)->submitForm(['program_day' => ['name' => 'Piraté']], 'save');
        self::assertResponseStatusCodeSame(403);
        self::assertSame('Program', $this->reload($program)->getName());
        self::assertSame(['Upper'], $this->dayNames($program));

        // Another coach does not even see it.
        $this->client->loginUser(self::createUser('other-coach@program-controller.test', [User::ROLE_COACH]));
        $this->client->request('GET', '/programs/'.$program->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheAuthorEditsTheGeneralInformation(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $this->client->loginUser($this->coach);

        $this->programForm($program)->submitForm(['program' => ['name' => 'X']], 'save');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[data-slot="field-error"]');
        self::assertSame('Program', $this->reload($program)->getName(), 'Nothing is saved.');

        $this->programForm($program)->submitForm(['program' => ['name' => 'Force', 'plannedWeeks' => '10']], 'save');
        self::assertResponseRedirects('/programs/'.$program->getId());
        self::assertSame('Force', $this->reload($program)->getName());
        self::assertSame(10, $this->reload($program)->getPlannedWeeks());
        self::assertSame($this->athlete->getId(), $this->reload($program)->getAthlete()->getId(), 'The athlete does not change.');
    }

    public function testCoachCannotWriteForSomeoneElsesAthlete(): void
    {
        $stranger = self::createUser('stranger@program-controller.test', [User::ROLE_ATHLETE]);
        $this->client->loginUser($this->coach);

        $this->programForm()->submitForm(['program' => [
            'name' => 'Intrusion',
            'athlete' => (string) $stranger->getId(),
            'startDate' => '2026-12-07',
            'plannedWeeks' => '4',
        ]], 'save');

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->findProgram($this->coach, 'Intrusion'));
    }

    public function testTheAuthorDuplicatesAProgramEvenArchived(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $this->week($program)->addDay('Upper');
        $this->reload($program, clear: false)->archive();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/programs/'.$program->getId());
        self::assertSelectorNotExists('[data-test="program-form"]', 'An archived program is no longer edited.');
        $this->client->submit($crawler->filter('[data-test="program-duplicate"]')->form());

        $copy = $this->findProgram($this->coach, 'Program (copie)');
        self::assertNotNull($copy);
        self::assertResponseRedirects('/programs/'.$copy->getId());
        self::assertSame(ProgramStatus::Draft, $copy->getStatus());
        self::assertSame($this->athlete->getId(), $copy->getAthlete()->getId());
        self::assertSame(['Upper'], $this->dayNames($copy));
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Programme dupliqué');
    }

    public function testFormsAreProtectedAgainstForgery(): void
    {
        $program = $this->createProgram($this->coach, $this->coach);
        $this->client->loginUser($this->coach);

        // An invalid CSRF token is an authentication failure: the firewall sends back to the login.
        $this->client->request('POST', '/programs/'.$program->getId().'/archive', ['_token' => 'forged']);
        self::assertResponseRedirects('/login');
        $this->client->loginUser($this->coach);
        $this->client->request('POST', '/programs/'.$program->getId().'/duplicate', ['_token' => 'forged']);
        self::assertResponseRedirects('/login');
        self::assertCount(1, self::getContainer()->get(ProgramRepository::class)->findBy(['author' => $this->coach->getId()]));
        self::assertSame(ProgramStatus::Draft, $this->reload($program)->getStatus());
    }

    public function testTheAdminHasNoProgramPage(): void
    {
        $this->client->loginUser(self::createUser('admin@program-controller.test', [User::ROLE_ADMIN]));

        $this->client->request('GET', '/programs');
        self::assertResponseStatusCodeSame(403);
    }

    public function testSidebarLinksToThePrograms(): void
    {
        $this->client->loginUser($this->athlete);

        $this->client->request('GET', '/programs/new');

        self::assertSelectorTextContains('[data-test="sidebar-section-training"] [data-active="true"]', 'Programmes');
    }

    private function assertASecondProgramIsRefused(User $athlete): void
    {
        $this->client->request('GET', '/programs');
        self::assertSelectorNotExists('[data-test="program-new"]');
        self::assertSelectorTextContains('[data-test="program-quota"]', 'Vous avez déjà créé votre programme');

        $this->client->request('GET', '/programs/new');
        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('[data-test="program-quota"]', 'Les programmes créés par votre coach ne comptent pas');

        $this->programForm()->submitForm(['program' => [
            'name' => 'Deuxième programme',
            'startDate' => '2026-12-07',
            'plannedWeeks' => '4',
        ]], 'save');
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->findProgram($athlete, 'Deuxième programme'));
    }

    private function createProgram(User $athlete, User $author): Program
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($em->find(User::class, $athlete->getId()) ?? $athlete, $em->find(User::class, $author->getId()) ?? $author, 'Program', new \DateTimeImmutable('today'));
        $program->addWeek();
        $em->persist($program);
        $em->flush();

        return $program;
    }

    private function programForm(?Program $program = null): TestLiveComponent
    {
        $component = $this->createLiveComponent('ProgramForm', ['program' => $program], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function daysComponent(ProgramWeek $week): TestLiveComponent
    {
        $component = $this->createLiveComponent('ProgramDays', ['week' => $week], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    /**
     * After a request the kernel has rebooted: read the program again from the current container.
     */
    private function reload(Program $program, bool $clear = true): Program
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        if ($clear) {
            $em->clear();
        }

        return $em->find(Program::class, $program->getId()) ?? self::fail('The program is gone.');
    }

    private function week(Program $program): ProgramWeek
    {
        $week = $this->reload($program)->getWeeks()->first();

        return $week instanceof ProgramWeek ? $week : self::fail('The program has no week.');
    }

    /**
     * @return list<string>
     */
    private function dayNames(Program $program): array
    {
        return array_map(static fn (ProgramDay $day): string => $day->getName(), $this->week($program)->getOrderedDays());
    }

    private function findProgram(User $author, string $name): ?Program
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        return self::getContainer()->get(ProgramRepository::class)->findOneBy(['author' => $author->getId(), 'name' => $name]);
    }
}
