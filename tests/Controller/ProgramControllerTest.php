<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\ProgramStatus;
use App\Enum\SetTechnique;
use App\Repository\ProgramRepository;
use App\Service\AccountEraser;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * A2 · Following a program week by week (read view, launching a day) and C3 · creating a program and organising its days through HTTP, for a coach (for an athlete or
 * themself) and an athlete on their own (quota of one program, archived ones included). The forms
 * are Live Components (ProgramForm, ProgramDays), submitted through their own
 * requests (/_components) the way the browser does.
 */
final class ProgramControllerTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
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
        self::assertResponseRedirects('/programs/'.$program->getId().'/edit');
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
        // The tab and the removal's question keep the stored name: never a blank tab.
        self::assertSelectorTextSame(\sprintf('[data-test="day-tab-%d"]', $third->getId()), 'Arms');
        self::assertSelectorTextContains('[data-test="program-days"]', "Supprimer «\u{a0}Arms\u{a0}» ?");
        self::assertSelectorTextSame(\sprintf('[data-test="day-tab-%d"]', $first->getId()), 'Full Body / Upper');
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
        self::assertSelectorTextContains('[data-test="program-days"]', "Supprimer «\u{a0}Full Body / Upper\u{a0}» ?");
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
        self::assertStringContainsString('7/7 jours (maximum atteint)', $days->render()->toString());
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
        // The whole row opens the program: a chevron says so, and nothing else to do for its athlete.
        self::assertSelectorExists('[data-test="program-table"] tbody [data-slot="row-chevron"]');
        self::assertSelectorNotExists('[data-test="program-edit"]');
        self::assertCount(0, $crawler->filter('[data-test="program-archive"]'), 'The athlete does not archive their coach’s program.');
    }

    public function testTheAthleteArchivesTheProgramOfACoachWhoDeletedTheirAccount(): void
    {
        $program = $this->reload($this->createProgram($this->athlete, $this->coach), clear: false)->activate();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get(AccountEraser::class)->erase($this->coach);
        // As a new request would: nothing loaded before the deletion.
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->client->loginUser($this->athlete);

        // Otherwise this active program, which nobody can edit any more, blocks their next one.
        $crawler = $this->client->request('GET', '/programs');
        $this->client->submit($crawler->filter(\sprintf('form[action="/programs/%d/archive"]', $program->getId()))->form());

        self::assertResponseRedirects('/programs');
        self::assertSame(ProgramStatus::Archived, $this->reload($program)->getStatus());
    }

    public function testTheAthleteFollowsThePlayedWeekDayByDayAndLaunchesADay(): void
    {
        // Started 8 days ago: week 2 is the current one, still a draft, so week 1 is replayed.
        $program = $this->reload($this->createProgram($this->athlete, $this->coach, new \DateTimeImmutable('-8 days')), clear: false);
        $program->setName('Hypertrophie')->setPlannedWeeks(6);
        $first = $program->getWeeks()->first() ?: self::fail('No week 1.');
        $upper = $first->addDay('Upper');
        $press = $upper->addExercise(self::createExercise($this->coach, 'Chest Press', Muscle::Chest, 'Développé machine'));
        $press->getPrescription()->setSets(3)->setReps(8, 12);
        $row = $upper->addExercise(self::createExercise($this->coach, 'Seated Row', Muscle::Back, 'Rowing assis'));
        $upper->groupExercises([$press, $row], SetTechnique::Superset);
        $lower = $first->addDay('Lower');
        $first->publish();
        $program->duplicateWeek($first);
        $program->activate();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->athlete);

        $crawler = $this->client->request('GET', '/programs/'.$program->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="program-name"]', 'Hypertrophie');
        self::assertSelectorTextContains('[data-test="program-coach"]', 'Coach : Camille Coach');
        self::assertSelectorTextContains('[data-test="program-week-progress"]', 'Semaine 1/6');
        self::assertSelectorNotExists('[data-test="program-athlete"]', 'The athlete is the viewer.');
        self::assertSelectorTextContains('[data-test="week-replayed"]', 'vous rejouez la semaine 1');
        // A tab per day, the first one shown: its exercises with their compact prescription, the block visible.
        self::assertSelectorTextContains('[data-test="day-tabs"]', 'Upper');
        self::assertSelectorTextContains('[data-test="day-tabs"]', 'Lower');
        self::assertSelectorTextContains(\sprintf('[data-test="exercise-%d"] [data-test="exercise-name"]', $press->getId()), 'Développé machine');
        self::assertSelectorTextContains(\sprintf('[data-test="exercise-%d"] [data-test="exercise-sets-reps"]', $press->getId()), '3 × 8–12');
        self::assertSelectorTextContains('[data-test="exercise-block"]', 'Superset A + B');
        // Read only, even through the components: the athlete did not write it.
        self::assertSelectorNotExists('[data-test="program-edit"]');
        self::assertSelectorNotExists('[data-test="day-add"]');
        self::assertSelectorNotExists('[data-test="exercise-add"]');

        self::assertCount(1, $crawler->filter('[data-test="day-start"]'), 'The shown day can be launched.');

        // Another day is selected (a tab, kept in the URL), then launched.
        $days = $this->createLiveComponent('ProgramDays', ['week' => $this->week($program)], $this->client);
        $days->call('select', ['day' => $lower->getId()]);
        self::assertSelectorExists(\sprintf('[data-test="day-tab-%d"][aria-selected="true"]', $lower->getId()));
        $crawler = $this->client->request('GET', '/programs/'.$program->getId().'?day='.$lower->getId());
        $this->client->submit($crawler->filter('[data-test="day-start"]')->form());
        $session = self::getContainer()->get(EntityManagerInterface::class)->getRepository(WorkoutSession::class)->findOneBy(['programDay' => $lower->getId()]);
        self::assertInstanceOf(WorkoutSession::class, $session);
        self::assertResponseRedirects(\sprintf('/sessions/%d/check-in', $session->getId()), 303);
        self::assertSame($this->athlete->getId(), $session->getAthlete()->getId());

        // While it is paused, every day offers to resume it rather than launch another one.
        $this->client->request('GET', '/programs/'.$program->getId());
        self::assertSelectorNotExists('[data-test="day-start"]');
        self::assertSelectorExists(\sprintf('[data-test="day-resume"][href="/sessions/%d"]', $session->getId()));
        self::assertSelectorTextContains('[data-test="day-paused"]', 'Séance en pause : Lower');
    }

    public function testOnlyTheAuthorSeesEdit(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $week = $this->week($program);
        $week->addDay('Upper');
        $week->publish();
        $this->reload($program, clear: false)->activate();
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        // The coach who wrote it reads it as the athlete does, edits it from there, and does not launch it.
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/programs/'.$program->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="program-athlete"]', 'Athlète : Alex Athlete');
        self::assertSelectorNotExists('[data-test="day-add"]', 'Read only, the editor is one click away.');
        self::assertSelectorNotExists('[data-test="day-start"]', 'Only the athlete plays their program.');
        $this->client->click($crawler->filter('[data-test="program-edit"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="program-form"]');
        self::assertSelectorExists('[data-test="day-add"]');

        // The athlete does not see it, nor may open the editor.
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', '/programs/'.$program->getId());
        self::assertSelectorNotExists('[data-test="program-edit"]');
        self::assertSelectorExists('[data-test="day-start"]');
        $this->client->request('GET', '/programs/'.$program->getId().'/edit');
        self::assertResponseStatusCodeSame(403);

        // An athlete who wrote their own program edits it: it has no coach.
        $autonomous = self::createUser('autonomous@program-controller.test', [User::ROLE_ATHLETE]);
        $own = $this->createProgram($autonomous, $autonomous);
        $this->client->loginUser($autonomous);
        $this->client->request('GET', '/programs/'.$own->getId());
        self::assertSelectorTextContains('[data-test="program-coach"]', 'Programme personnel');
        self::assertSelectorExists('[data-test="program-edit"]');
        self::assertSelectorTextContains('[data-test="no-published-week"]', 'Aucune semaine publiée');
    }

    public function testOnlyTheAuthorEditsAProgram(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $week = $this->week($program);
        $week->addDay('Upper');
        $week->publish();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->athlete);

        $this->client->request('GET', '/programs/'.$program->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="program-form"]');
        self::assertSelectorNotExists('[data-test="program-edit"]');
        self::assertSelectorTextContains('[data-test="day-tabs"]', 'Upper');
        self::assertSelectorNotExists('[data-test="day-add"]');
        self::assertSelectorNotExists('[data-test="program-archive"]');
        $this->client->request('GET', '/programs/'.$program->getId().'/edit');
        self::assertResponseStatusCodeSame(403);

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
        self::assertResponseRedirects('/programs/'.$program->getId().'/edit');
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

    /**
     * docs/ux-guidelines.md, §3: archiving from a filtered list comes back to it as it was.
     */
    public function testArchivingComesBackToTheFilteredList(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $query = 'q=program&status=draft&sort=name&direction=asc';
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/programs?'.$query);
        $this->client->submit($crawler->filter(\sprintf('form[action="/programs/%d/archive?%s"]', $program->getId(), $query))->form());

        self::assertResponseRedirects('/programs?'.$query);
        self::assertSame(ProgramStatus::Archived, $this->reload($program)->getStatus());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Programme archivé.');
    }

    /**
     * A filter typed by hand that the list doesn't know is ignored, never a 404.
     */
    public function testArchivingIgnoresAnInvalidFilterInTheUrl(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $this->client->loginUser($this->coach);

        $form = $this->client->request('GET', '/programs')->filter(\sprintf('form[action="/programs/%d/archive"]', $program->getId()))->form();
        $this->client->request('POST', $form->getUri().'?status=bogus&sort=name&direction=asc', $form->getPhpValues());
        self::assertResponseRedirects('/programs?sort=name&direction=asc');
        self::assertSame(ProgramStatus::Archived, $this->reload($program)->getStatus());
    }

    public function testTheAuthorDuplicatesAProgramEvenArchived(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $this->week($program)->addDay('Upper');
        $this->reload($program, clear: false)->archive();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/programs/'.$program->getId());
        self::assertSelectorNotExists('[data-test="program-edit"]', 'An archived program is no longer edited.');
        $this->client->submit($crawler->filter('[data-test="program-duplicate"]')->form());

        $copy = $this->findProgram($this->coach, 'Program (copie)');
        self::assertNotNull($copy);
        self::assertResponseRedirects('/programs/'.$copy->getId().'/edit');
        self::assertSame(ProgramStatus::Draft, $copy->getStatus());
        self::assertSame($this->athlete->getId(), $copy->getAthlete()->getId());
        self::assertSame(['Upper'], $this->dayNames($copy));
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Programme dupliqué');
    }

    public function testTheAuthorPreparesTheNextWeekThenPublishesItAndTheProgram(): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $this->week($program)->addDay('Upper');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->coach);

        // Nothing to follow yet: the program is published once a week is.
        $crawler = $this->client->request('GET', '/programs/'.$program->getId().'/edit');
        $this->client->submit($crawler->filter('[data-test="program-publish"]')->form());
        self::assertResponseRedirects('/programs/'.$program->getId().'/edit');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Publiez au moins une semaine');
        self::assertSame(ProgramStatus::Draft, $this->reload($program)->getStatus());

        $this->client->submit($crawler->filter('[data-test="week-publish"]')->form());
        self::assertResponseRedirects('/programs/'.$program->getId().'/edit?week=1');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Semaine publiée');
        self::assertSelectorTextContains('[data-test="week-status"]', 'Publiée');
        self::assertSelectorNotExists('[data-test="week-publish"]', 'Already published.');

        // S2 = a copy of S1, a draft, shown next to be adapted.
        $this->client->submit($crawler->filter('[data-test="week-duplicate"]')->form());
        self::assertResponseRedirects('/programs/'.$program->getId().'/edit?week=2');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Semaine dupliquée');
        self::assertSelectorTextContains('[data-test="week-link-1"]', 'S1 publiée');
        self::assertSelectorTextContains('[data-test="week-link-2"]', 'S2 brouillon');
        self::assertSelectorExists('[data-test="week-link-2"][aria-current="page"]');
        self::assertSelectorTextContains('[data-test="day-tabs"]', 'Upper');
        $weeks = $this->reload($program)->getWeeks()->getValues();
        self::assertCount(2, $weeks);
        self::assertFalse($weeks[1]->isPublished());
        self::assertSame(['Upper'], array_map(static fn (ProgramDay $day): string => $day->getName(), $weeks[1]->getOrderedDays()));
        self::assertTrue($weeks[0]->isPublished(), 'The source week is unchanged.');
        self::assertCount(1, $weeks[0]->getDays());

        $this->client->submit($crawler->filter('[data-test="program-publish"]')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Programme publié');
        self::assertSelectorTextContains('[data-test="program-status"]', 'Actif');
        self::assertSelectorNotExists('[data-test="program-publish"]');
        self::assertSame(ProgramStatus::Active, $this->reload($program)->getStatus());

        // The athlete sees the published week only, and may change nothing.
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', '/programs/'.$program->getId().'?week=2');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="program-weeks"]', 'Semaine 1');
        self::assertSelectorNotExists('[data-test="week-link-2"]');
        self::assertSelectorNotExists('[data-test="week-duplicate"]');
        self::assertSelectorNotExists('[data-test="week-publish"]');
        self::assertSelectorNotExists('[data-test="program-publish"]');
        self::assertSelectorTextContains('[data-test="day-tabs"]', 'Upper');
    }

    #[TestWith(['q=program&status=draft'])]
    #[TestWith(['athlete='])]
    public function testTheEditorsActionsKeepTheWayBack(string $query): void
    {
        $program = $this->createProgram($this->athlete, $this->coach);
        $edit = \sprintf('/programs/%d/edit?', $program->getId());
        $query = 'athlete=' === $query ? $query.$this->athlete->getId() : $query;
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', $edit.$query);
        $this->client->submit($crawler->filter('[data-test="week-publish"]')->form());
        self::assertResponseRedirects($edit.$query.'&week=1');
        $this->client->submit($this->client->followRedirect()->filter('[data-test="week-duplicate"]')->form());
        self::assertResponseRedirects($edit.$query.'&week=2');
        $this->client->submit($this->client->followRedirect()->filter('[data-test="program-publish"]')->form());
        self::assertResponseRedirects($edit.$query);
    }

    public function testTheAthleteReplaysTheLastPublishedWeekWhileTheCurrentOneIsNotReady(): void
    {
        // Started 15 days ago: week 3 is the current one, still a draft.
        $program = $this->createProgram($this->athlete, $this->coach, new \DateTimeImmutable('-15 days'));
        $program = $this->reload($program, clear: false);
        $first = $program->getWeeks()->first() ?: self::fail('No week 1.');
        $first->addDay('Upper');
        $first->publish();
        $program->duplicateWeek($first)->publish()->getOrderedDays()[0]->setName('Upper (progression)');
        $program->duplicateWeek($first)->getOrderedDays()[0]->setName('Upper (not ready)');
        $program->activate();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->athlete);

        $this->client->request('GET', '/programs/'.$program->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="week-replayed"]', "La semaine 3 n'est pas encore prête : vous rejouez la semaine 2.");
        self::assertSelectorExists('[data-test="week-link-2"][aria-current="page"]');
        self::assertSelectorTextContains('[data-test="week-link-2"]', 'en cours');
        self::assertSelectorExists('[data-test="week-link-1"]');
        self::assertSelectorNotExists('[data-test="week-link-3"]', 'A draft week is hidden from the athlete.');
        self::assertSelectorTextContains('[data-test="day-tabs"]', 'Upper (progression)');

        // The author still works on every week in the editor, the last one by default.
        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/programs/'.$program->getId().'/edit');
        self::assertSelectorNotExists('[data-test="week-replayed"]');
        self::assertSelectorExists('[data-test="week-link-3"][aria-current="page"]');
    }

    public function testAProgramIsNotPublishedWhileTheAthleteFollowsAnother(): void
    {
        $current = $this->createProgram($this->athlete, $this->coach);
        $this->reload($current, clear: false)->activate();
        $next = $this->createProgram($this->athlete, $this->coach);
        $this->week($next)->publish();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/programs/'.$next->getId().'/edit');
        $this->client->submit($crawler->filter('[data-test="program-publish"]')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Cet athlète suit déjà un programme actif');
        self::assertSame(ProgramStatus::Draft, $this->reload($next)->getStatus());
        self::assertSame(ProgramStatus::Active, $this->reload($current)->getStatus());
    }

    public function testACoachIsToldTheActiveProgramThatBlocksTheirsIsNotTheirOwn(): void
    {
        $own = $this->createProgram($this->athlete, $this->athlete);
        $this->reload($own, clear: false)->activate();
        $next = $this->createProgram($this->athlete, $this->coach);
        $this->week($next)->publish();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/programs/'.$next->getId().'/edit');
        $this->client->submit($crawler->filter('[data-test="program-publish"]')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('[data-test="flash-destructive"]', "un programme actif que vous n'avez pas créé");
        self::assertSame(ProgramStatus::Draft, $this->reload($next)->getStatus());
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
        foreach (['/publish', '/weeks/1/publish', '/weeks/1/duplicate'] as $action) {
            $this->client->loginUser($this->coach);
            $this->client->request('POST', '/programs/'.$program->getId().$action, ['_token' => 'forged']);
            self::assertResponseRedirects('/login', message: $action);
        }
        self::assertSame(ProgramStatus::Draft, $this->reload($program)->getStatus());
        self::assertCount(1, $this->reload($program)->getWeeks());
        self::assertFalse($this->week($program)->isPublished());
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
        self::assertSelectorExists('[data-test="program-back"][href="/programs"]');

        $this->programForm()->submitForm(['program' => [
            'name' => 'Deuxième programme',
            'startDate' => '2026-12-07',
            'plannedWeeks' => '4',
        ]], 'save');
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->findProgram($athlete, 'Deuxième programme'));
    }

    private function createProgram(User $athlete, User $author, ?\DateTimeImmutable $startDate = null): Program
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($em->find(User::class, $athlete->getId()) ?? $athlete, $em->find(User::class, $author->getId()) ?? $author, 'Program', $startDate ?? new \DateTimeImmutable('today'));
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
        $component = $this->createLiveComponent('ProgramDays', ['week' => $week, 'editMode' => true], $this->client);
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
