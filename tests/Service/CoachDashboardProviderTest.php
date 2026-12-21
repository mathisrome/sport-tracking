<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\CoachDashboard;
use App\Dto\CoachedAthleteRow;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Service\CoachDashboardProvider;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * C1 · What the coach's dashboard reads: the active athletes only, their week, their last session and
 * the latest completed sessions.
 */
final class CoachDashboardProviderTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use CreatesCoachAthleteLinks;
    use CreatesUsers;

    private EntityManagerInterface $em;
    private User $coach;

    protected function setUp(): void
    {
        // Wednesday of week 1 of the programs below (a Monday start).
        self::mockTime('2026-12-02 10:00');
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->coach = self::createUser('coach@coach-dashboard-provider.test', [User::ROLE_COACH]);
    }

    public function testAnAthleteIsShownWithTheirProgramTheirWeekAndTheirLastSession(): void
    {
        $athlete = $this->createAthlete('athlete', 'Sacha', 'Sportif');
        self::createActiveLink($this->coach, $athlete);
        $program = $this->createProgram($athlete, 'Force', ['Push', 'Pull', 'Legs']);
        $this->play($program, 0, '2026-11-30 18:00');
        $this->play($program, 1, '2026-12-01 18:00');
        // Neither counts as the last session, though they started later.
        $this->play($program, 2, '2026-12-01 20:00', 'abandon');
        $this->play($program, 2, '2026-12-02 08:00', null);
        // Not the program they follow now.
        $this->em->persist(new Program($athlete, $this->coach, 'Brouillon', new \DateTimeImmutable('2026-11-30')));
        $this->em->flush();

        $rows = $this->dashboard()->athletes;

        self::assertCount(1, $rows);
        self::assertSame($athlete->getId(), $rows[0]->athleteId);
        self::assertSame('Sacha Sportif', $rows[0]->name);
        self::assertSame('Force', $rows[0]->programName);
        self::assertTrue($rows[0]->hasPlannedDays());
        $week = $rows[0]->week ?? self::fail('No played week.');
        self::assertSame(2, $week->done());
        self::assertSame(3, $week->planned());
        self::assertSame('2026-12-01 19:00', $rows[0]->lastSessionAt?->format('Y-m-d H:i'));
    }

    public function testEachAthleteKeepsTheirOwnDataByName(): void
    {
        // No active program, but a session on the archived one.
        $zoe = $this->createAthlete('zoe', 'Zoé', 'Zidane');
        $archived = $this->createProgram($zoe, 'Ancien', ['Push']);
        $this->play($archived, 0, '2026-11-20 18:00');
        $archived->archive();
        // Nothing at all.
        $alex = $this->createAthlete('alex', 'Alex', 'Martin');
        // An active program, no published week.
        $lou = $this->createAthlete('lou', 'Lou', 'Bernard');
        $unpublished = new Program($lou, $this->coach, 'À venir', new \DateTimeImmutable('2026-11-30'))->activate();
        $unpublished->addWeek()->addDay('Push');
        $this->em->persist($unpublished);
        // An active program whose published week has no day.
        $max = $this->createAthlete('max', 'Max', 'Petit');
        $this->createProgram($max, 'Vide', []);
        foreach ([$zoe, $alex, $lou, $max] as $athlete) {
            self::createActiveLink($this->coach, $athlete);
        }
        $this->em->flush();

        self::assertSame(
            [
                ['Lou Bernard', 'À venir', false, null],
                ['Alex Martin', null, false, null],
                ['Max Petit', 'Vide', false, null],
                ['Zoé Zidane', null, false, '2026-11-20'],
            ],
            array_map(
                static fn (CoachedAthleteRow $row): array => [$row->name, $row->programName, $row->hasPlannedDays(), $row->lastSessionAt?->format('Y-m-d')],
                $this->dashboard()->athletes,
            ),
        );
    }

    public function testEachAthletesWeekIsTheOneTheyPlay(): void
    {
        self::mockTime('2026-12-09 10:00');
        $ana = $this->createAthlete('ana', 'Ana', 'Abel');
        $ben = $this->createAthlete('ben', 'Ben', 'Blanc');
        foreach ([$ana, $ben] as $athlete) {
            self::createActiveLink($this->coach, $athlete);
        }
        // Ana plays week 2, week 3 being a draft; Ben replays week 1, done once last week.
        $program = $this->createProgram($ana, 'Force', ['Push', 'Pull', 'Legs']);
        $second = $program->addWeek()->publish();
        $second->addDay('Upper');
        $second->addDay('Lower');
        $program->addWeek()->addDay('Draft');
        $this->em->flush();
        $this->play($program, 0, '2026-12-01 18:00');
        $this->play($program, 1, '2026-12-08 18:00', week: 2);
        $replayed = $this->createProgram($ben, 'Volume', ['Push', 'Pull', 'Legs']);
        $this->play($replayed, 0, '2026-12-01 18:00');

        self::assertSame(
            [['Ana Abel', 2, 1, 2], ['Ben Blanc', 1, 0, 3]],
            array_map(
                static fn (CoachedAthleteRow $row): array => [$row->name, $row->week?->week->getNumber(), $row->week?->done(), $row->week?->planned()],
                $this->dashboard()->athletes,
            ),
        );
    }

    public function testTheFeedIsTheTenLatestCompletedSessionsOfAllTheAthletes(): void
    {
        $programs = [];
        foreach (['first', 'second'] as $name) {
            $athlete = $this->createAthlete($name);
            self::createActiveLink($this->coach, $athlete);
            $programs[] = $this->createProgram($athlete, 'Program '.$name, ['Push']);
        }
        $expected = [];
        // Twelve sessions, one a day, each athlete in turn: the two oldest don't fit.
        for ($day = 1; $day <= 12; ++$day) {
            $expected[] = $this->play($programs[$day % 2], 0, \sprintf('2026-11-%02d 18:00', $day))->getId();
        }
        $this->play($programs[0], 0, '2026-12-01 18:00', 'abandon');
        $this->play($programs[1], 0, '2026-12-02 08:00', null);

        self::assertSame(\array_slice(array_reverse($expected), 0, 10), $this->sessionIds());
    }

    public function testTheFeedFollowsTheEndOfTheSessionsThenTheirCreation(): void
    {
        $athlete = $this->createAthlete('athlete');
        self::createActiveLink($this->coach, $athlete);
        $program = $this->createProgram($athlete, 'Force', ['Push']);
        $long = $this->play($program, 0, '2026-12-01 08:00', duration: '+5 hours');
        $short = $this->play($program, 0, '2026-12-01 09:00');
        $sameEnd = $this->play($program, 0, '2026-12-01 12:00');

        self::assertSame([$sameEnd->getId(), $long->getId(), $short->getId()], $this->sessionIds());
    }

    public function testNothingOfAnyoneButTheActiveAthletesIsRead(): void
    {
        $otherCoach = self::createUser('other-coach@coach-dashboard-provider.test', [User::ROLE_COACH]);
        $foreign = $this->createAthlete('foreign');
        self::createActiveLink($otherCoach, $foreign);
        $former = $this->createAthlete('former');
        self::persistLink(self::activeLink($this->coach, $former)->end());
        $invited = $this->createAthlete('invited');
        self::createInvitation($this->coach, (string) $invited->getEmail());
        // The coach trains too: their own sessions are on their home page, not here.
        foreach ([$foreign, $former, $invited, $this->coach] as $user) {
            $this->play($this->createProgram($user, 'Force', ['Push']), 0, '2026-12-01 18:00');
        }

        $dashboard = $this->dashboard();

        self::assertSame([], $dashboard->athletes);
        self::assertSame([], $dashboard->sessions);
    }

    private function dashboard(): CoachDashboard
    {
        // Read from the database, not from what the test holds in memory.
        $this->em->clear();

        return self::getContainer()->get(CoachDashboardProvider::class)->for($this->coach);
    }

    /**
     * @return list<?int>
     */
    private function sessionIds(): array
    {
        return array_map(static fn (WorkoutSession $session): ?int => $session->getId(), $this->dashboard()->sessions);
    }

    private function createAthlete(string $name, ?string $firstName = null, ?string $lastName = null): User
    {
        return self::createUser($name.'@coach-dashboard-provider.test', [User::ROLE_ATHLETE], firstName: $firstName, lastName: $lastName);
    }

    /**
     * An active program, its week 1 published.
     *
     * @param list<string> $days
     */
    private function createProgram(User $athlete, string $name, array $days): Program
    {
        $program = new Program($athlete, $this->coach, $name, new \DateTimeImmutable('2026-11-30'))->activate();
        $week = $program->addWeek()->publish();
        foreach ($days as $day) {
            $week->addDay($day);
        }
        $this->em->persist($program);
        $this->em->flush();

        return $program;
    }

    /**
     * @param 'finish'|'abandon'|null $end
     */
    private function play(Program $program, int $day, string $startedAt, ?string $end = 'finish', string $duration = '+1 hour', int $week = 1): WorkoutSession
    {
        $start = new \DateTimeImmutable($startedAt);
        $session = WorkoutSession::start($program->getWeek($week)?->getOrderedDays()[$day] ?? self::fail('No such day.'), $week, $start);
        if (null !== $end) {
            $session->{$end}($start->modify($duration));
        }
        $this->em->persist($session);
        $this->em->flush();

        return $session;
    }
}
