<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Program;
use App\Entity\User;
use App\Service\ProgramSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The week an athlete plays today (§5.3): the most recent published week up to the current one, the
 * last published one being replayed while the current week is not ready.
 */
final class ProgramScheduleTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    /** A Monday: week 1 runs to 2026-12-06, week 2 from 2026-12-07, week 3 from 2026-12-14. */
    private const string START = '2026-11-30';

    /**
     * @param list<int> $published numbers of the published weeks among S1…S4
     */
    #[DataProvider('days')]
    public function testThePlayedWeek(string $today, array $published, int $currentWeek, ?int $playedWeek): void
    {
        self::mockTime($today);
        $program = $this->program($published);

        $schedule = self::getContainer()->get(ProgramSchedule::class);

        self::assertSame($currentWeek, $schedule->currentWeekNumber($program));
        self::assertSame($playedWeek, $schedule->playedWeek($program)?->getNumber());
    }

    /**
     * @return iterable<string, array{string, list<int>, int, ?int}>
     */
    public static function days(): iterable
    {
        yield 'first day' => ['2026-11-30 07:00', [1, 2], 1, 1];
        yield 'last day of week 1' => ['2026-12-06 23:00', [1, 2], 1, 1];
        yield 'week 2, published' => ['2026-12-07 07:00', [1, 2], 2, 2];
        yield 'week 3 not ready: week 2 is replayed' => ['2026-12-15 07:00', [1, 2], 3, 2];
        yield 'long after: the last published week is replayed' => ['2027-03-01 07:00', [1, 2], 14, 2];
        yield 'a draft between two published weeks is skipped' => ['2026-12-08 07:00', [1, 3], 2, 1];
        yield 'before the start date' => ['2026-11-20 07:00', [1], 1, 1];
        yield 'only a later week is published: it is played' => ['2026-12-01 07:00', [2], 1, 2];
        yield 'nothing published yet' => ['2026-12-15 07:00', [], 3, null];
    }

    /**
     * @param list<int> $published
     */
    private function program(array $published): Program
    {
        $athlete = (new User())->setEmail('athlete@program-schedule.test');
        $program = new Program($athlete, $athlete, 'Program', new \DateTimeImmutable(self::START));
        for ($number = 1; $number <= 4; ++$number) {
            $week = $program->addWeek();
            if (\in_array($number, $published, true)) {
                $week->publish();
            }
        }

        return $program;
    }
}
