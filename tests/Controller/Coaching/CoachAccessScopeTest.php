<?php

declare(strict_types=1);

namespace App\Tests\Controller\Coaching;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\LogsWorkoutSessions;
use App\ValueObject\Load;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;

/**
 * §3 · What a coach sees of an athlete, on every page that shows it: the programs they wrote and the
 * sessions launched on them since they coach the athlete. Not what the athlete does alone, did with
 * another coach, or did on the coach's own programs before the current link.
 */
final class CoachAccessScopeTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use LogsWorkoutSessions;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private Exercise $bench;
    /** @var array<string, Program> */
    private array $programs = [];
    /** @var array<string, WorkoutSession> */
    private array $sessions = [];

    protected function setUp(): void
    {
        // The week of the visible session, which is also the first one of the program: day 1 was played on Monday,
        // before the coach came back.
        self::mockTime('2026-06-05 10:00');
        $this->client = self::createFrenchClient();
        // First: deleting the athlete deletes the sessions that hold the coaches' exercises.
        $this->athlete = self::createUser('athlete@coach-access-scope.test', [User::ROLE_ATHLETE]);
        $this->coach = self::createUser('coach@coach-access-scope.test', [User::ROLE_COACH]);
        $formerCoach = self::createUser('former-coach@coach-access-scope.test', [User::ROLE_COACH]);
        $this->bench = self::createExercise($this->coach, 'Bench Press');
        // A first link with the same coach, ended, then the current one.
        self::persistLink(self::activeLink($this->coach, $this->athlete, '2026-05-01')->end(new \DateTimeImmutable('2026-06-02')));
        self::persistLink(self::activeLink($formerCoach, $this->athlete, '2026-02-01')->end(new \DateTimeImmutable('2026-04-01')));
        self::createActiveLink($this->coach, $this->athlete, '2026-06-03 12:00');

        $this->programs = [
            'alone' => $this->program($this->athlete, 'Programme perso'),
            'former' => $this->program($formerCoach, 'Programme ancien coach'),
            'coach' => $this->program($this->coach, 'Programme du coach')->activate(),
        ];
        $this->sessions = [
            'former' => $this->play('former', 0, '2026-03-02 18:00', '61', self::createExercise($formerCoach, 'Former Row')),
            'before' => $this->play('coach', 0, '2026-06-01 18:00', '62', self::createExercise($this->coach, 'Before Curl')),
            'visible' => $this->play('coach', 1, '2026-06-04 18:00', '63'),
            // The latest of all, on a program of their own, since the current link.
            'alone' => $this->play('alone', 0, '2026-06-04 20:00', '64', self::createExercise($this->coach, 'Alone Squat')),
        ];
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($this->sessions as $name => $session) {
            $em->persist(new WellnessCheckIn($session)->setNote('Check-in '.$name));
        }
        $em->flush();
    }

    public function testTheDashboardOnlyCountsWhatTheCoachFollows(): void
    {
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['dashboard-session-'.$this->sessions['visible']->getId()],
            $crawler->filter('[data-test="dashboard-sessions"] [role="listitem"]')->extract(['data-test']),
        );
        self::assertSelectorTextSame('[data-test="athlete-program"]', 'Programme du coach');
        self::assertSelectorTextSame('[data-test="athlete-week"]', 'Jours faits cette semaine : 1 sur 2');
        self::assertSelectorTextSame('[data-test="athlete-last-session"]', 'Dernière séance le 4 juin 2026');
    }

    public function testAnActiveProgramTheCoachDidNotWriteIsNotOnTheDashboard(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->programs['coach']->archive();
        $em->flush();
        $this->programs['alone']->activate();
        $em->flush();

        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/coaching');

        self::assertSelectorTextSame('[data-test="athlete-program"]', 'Aucun programme actif de votre part');
        self::assertSelectorTextNotContains('main', 'Programme perso');
    }

    public function testTheAthletePageOnlyListsWhatTheCoachFollows(): void
    {
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId());

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['program-row-'.$this->programs['coach']->getId()],
            $crawler->filter('[data-test^="program-row-"]')->extract(['data-test']),
        );
        self::assertSame(
            ['session-row-'.$this->sessions['visible']->getId()],
            $crawler->filter('[data-test^="session-row-"]')->extract(['data-test']),
        );
        // Progression: the exercise of the visible session alone, with that session alone.
        self::assertSame([(string) $this->bench->getId()], $crawler->filter('[data-test="progress-exercise"] option')->extract(['value']));
        self::assertSame(['10 × 63 kg'], $crawler->filter('[data-test="progress-session-sets"]')->each(static fn ($sets): string => $sets->text()));
        // Wellness: the check-in of the visible session alone.
        self::assertSame(
            ['wellness-session-'.$this->sessions['visible']->getId()],
            $crawler->filter('[data-test^="wellness-session-"]')->extract(['data-test']),
        );
        foreach (['61', '62', '64'] as $load) {
            self::assertStringNotContainsString($load.' kg', $crawler->filter('main')->text());
        }
    }

    public function testACoachWithNothingToSeeIsNotToldTheAthleteDoesNothing(): void
    {
        $newCoach = self::createUser('new-coach@coach-access-scope.test', [User::ROLE_COACH]);
        self::links()->findActiveForAthlete($this->athlete)?->end();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::createActiveLink($newCoach, $this->athlete);

        $this->client->loginUser($newCoach);
        $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId());

        self::assertSelectorTextContains('[data-test="athlete-programs"]', "Vous n'avez pas encore créé de programme pour cet athlète.");
        self::assertSelectorTextContains('[data-test="athlete-sessions"]', 'Aucune séance sur vos programmes pour le moment.');
        self::assertSelectorTextContains('[data-test="progress-empty"]', 'Aucune série enregistrée sur vos programmes.');
        self::assertSelectorTextContains('[data-test="wellness-empty"]', 'Aucune forme indiquée avant une séance sur vos programmes.');
    }

    public function testTheReviewComparesWithNoSessionTheCoachMayNotRead(): void
    {
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', \sprintf('/sessions/%d/recap', $this->sessions['visible']->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="workout-review-check-in-note"]', 'Check-in visible');
        self::assertSelectorTextSame('[data-test="workout-review-previous"]', 'Aucune séance précédente à comparer pour cet exercice.');
        self::assertCount(0, $crawler->filter('[data-test^="workout-review-change-"]'));

        // The next one is compared with the last one they may read, not with the athlete's own.
        $next = $this->play('coach', 1, '2026-06-05 08:00', '65');
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $next->getId()));
        self::assertSelectorTextContains('[data-test="workout-review-previous"]', '4 juin 2026');
        self::assertSelectorExists('[data-test="workout-review-change-up"]');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function sessions(): iterable
    {
        yield 'on their program, since the link' => ['visible', true];
        yield 'on their program, before the link' => ['before', false];
        yield 'with another coach' => ['former', false];
        yield 'alone' => ['alone', false];
    }

    #[DataProvider('sessions')]
    public function testASessionOutsideTheScopeDoesNotOpenByItsAddress(string $name, bool $open): void
    {
        foreach (['', '/recap', '/check-in'] as $page) {
            $url = \sprintf('/sessions/%d%s', $this->sessions[$name]->getId(), $page);
            $this->client->loginUser($this->coach);
            $this->client->request('GET', $url);
            self::assertSame(!$open, Response::HTTP_FORBIDDEN === $this->client->getResponse()->getStatusCode(), $url);

            // Its athlete keeps it all.
            $this->client->loginUser($this->athlete);
            $this->client->request('GET', $url);
            self::assertNotSame(403, $this->client->getResponse()->getStatusCode(), $url);
        }
    }

    public function testAProgramTheCoachDidNotWriteDoesNotOpenByItsAddress(): void
    {
        $this->client->loginUser($this->coach);
        foreach (['alone' => 403, 'former' => 403, 'coach' => 200] as $name => $status) {
            $this->client->request('GET', '/programs/'.$this->programs[$name]->getId());
            self::assertResponseStatusCodeSame($status, $name);
        }
    }

    public function testTheAthleteKeepsTheirWholeHistory(): void
    {
        $this->client->loginUser($this->athlete);

        $crawler = $this->client->request('GET', '/sessions');
        foreach ($this->sessions as $name => $session) {
            self::assertGreaterThan(0, $crawler->filter(\sprintf('a[href*="/sessions/%d"]', $session->getId()))->count(), $name);
        }

        $crawler = $this->client->request('GET', '/progress?exercise='.$this->bench->getId());
        self::assertCount(4, $crawler->filter('[data-test="progress-session-open"]'));
        self::assertCount(4, $crawler->filter('[data-test="progress-exercise"] option'));
    }

    /**
     * A program of two days of the same exercise, its week published.
     */
    private function program(User $author, string $name): Program
    {
        $program = new Program($this->athlete, $author, $name, new \DateTimeImmutable('2026-06-01'));
        $week = $program->addWeek()->publish();
        foreach (['Jour A', 'Jour B'] as $day) {
            $week->addDay($day)->addExercise($this->bench)->getPrescription()->setSets(3)->setReps(6, 8);
        }
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        return $program;
    }

    /**
     * A completed session with one set of the bench press, and one of $extra: an exercise done there only.
     */
    private function play(string $program, int $day, string $startedAt, string $load, ?Exercise $extra = null): WorkoutSession
    {
        $day = $this->programs[$program]->getWeek(1)?->getOrderedDays()[$day] ?? self::fail('No such day.');
        if ($extra instanceof Exercise) {
            $day->addExercise($extra)->getPrescription()->setSets(1)->setReps(8);
            self::getContainer()->get(EntityManagerInterface::class)->flush();
        }
        $session = self::logSession($day, $startedAt, [[10, $load]]);
        if ($extra instanceof Exercise) {
            $done = $session->getExercises()[1];
            $done->logSet(SetType::Work, 1, 8, Load::tryFromInput($load, WeightUnit::Kg), null, null, $session->getStartedAt());
            self::getContainer()->get(EntityManagerInterface::class)->flush();
        }

        return $session;
    }
}
