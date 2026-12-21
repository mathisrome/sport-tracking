<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Service\ProgramSchedule;
use App\Service\WeekProgressProvider;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The days done of the played week (§6.2 A1, §6.3 C1): completed sessions of this calendar week only.
 */
final class WeekProgressProviderTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use CreatesUsers;

    private EntityManagerInterface $em;
    private Program $program;

    protected function setUp(): void
    {
        // Wednesday of week 1 (a Monday start).
        self::mockTime('2026-12-02 10:00');
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $athlete = self::createUser('athlete@week-progress.test', [User::ROLE_ATHLETE]);
        $this->program = new Program($athlete, $athlete, 'Program', new \DateTimeImmutable('2026-11-30'));
        $week = $this->program->addWeek()->publish();
        foreach (['Push', 'Pull', 'Legs'] as $name) {
            $week->addDay($name);
        }
        $this->em->persist($this->program);
        $this->em->flush();
    }

    public function testACompletedSessionCountsItsDayOnce(): void
    {
        $this->play($this->day(0), 'finish');
        $this->play($this->day(0), 'finish');

        $progress = $this->provider()->for($this->program) ?? self::fail('No played week.');

        self::assertSame(1, $progress->done());
        self::assertSame(3, $progress->planned());
        self::assertTrue($progress->isDone($this->day(0)));
        self::assertFalse($progress->isDone($this->day(1)));
        self::assertSame($this->day(1), $progress->nextDay());
    }

    public function testADaySkippedStaysTheNextOne(): void
    {
        $this->play($this->day(1), 'finish');

        self::assertSame($this->day(0), $this->provider()->for($this->program)?->nextDay());
    }

    public function testASessionInProgressOrAbandonedDoesNotCount(): void
    {
        $this->play($this->day(0), 'abandon');
        $this->play($this->day(1), null);

        self::assertSame(0, $this->provider()->for($this->program)?->done());
    }

    public function testNoNextDayOnceEveryDayIsDone(): void
    {
        foreach ([0, 1, 2] as $index) {
            $this->play($this->day($index), 'finish');
        }

        $progress = $this->provider()->for($this->program) ?? self::fail('No played week.');

        self::assertSame(3, $progress->done());
        self::assertNull($progress->nextDay());
    }

    public function testAReplayedWeekStartsAgainFromZero(): void
    {
        $this->play($this->day(0), 'finish');
        self::mockTime('2026-12-08 10:00');

        $progress = $this->provider()->for($this->program) ?? self::fail('No played week.');

        self::assertSame(1, $progress->week->getNumber());
        self::assertSame(0, $progress->done());
    }

    public function testNothingWithoutAPublishedWeek(): void
    {
        $athlete = new User()->setEmail('draft@week-progress.test');
        $program = new Program($athlete, $athlete, 'Draft', new \DateTimeImmutable('2026-11-30'));
        $program->addWeek();

        self::assertNull($this->provider()->for($program));
    }

    /**
     * @param 'finish'|'abandon'|null $end
     */
    private function play(ProgramDay $day, ?string $end): void
    {
        $now = new \DateTimeImmutable('2026-12-02 10:00');
        $session = WorkoutSession::start($day, self::getContainer()->get(ProgramSchedule::class)->currentWeekNumber($this->program), $now);
        if (null !== $end) {
            $session->{$end}($now->modify('+1 hour'));
        }
        $this->em->persist($session);
        $this->em->flush();
    }

    private function day(int $index): ProgramDay
    {
        return $this->program->getWeek(1)?->getOrderedDays()[$index] ?? self::fail('No such day.');
    }

    private function provider(): WeekProgressProvider
    {
        return self::getContainer()->get(WeekProgressProvider::class);
    }
}
