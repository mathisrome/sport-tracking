<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\ExerciseProgress;
use App\Dto\ProgressSession;
use App\Dto\ProgressWeek;
use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\WeightUnit;
use App\Service\ExerciseProgressProvider;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\LogsWorkoutSessions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A7 · The progression on an exercise (#38): the heaviest load and the volume of each week, and the
 * sessions, warm-ups excluded.
 */
final class ExerciseProgressProviderTest extends KernelTestCase
{
    use CreatesExercises;
    use CreatesUsers;
    use LogsWorkoutSessions;

    private EntityManagerInterface $em;
    private User $coach;
    private User $athlete;
    private Exercise $bench;
    private Exercise $curl;
    private ProgramWeek $week;
    private ProgramDay $day;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        // Deleting the users (on re-creation) deletes their programs, sessions and the coach's exercises.
        $this->coach = self::createUser('coach@exercise-progress.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@exercise-progress.test', [User::ROLE_ATHLETE]);
        $this->bench = self::createExercise($this->coach, 'Bench Press');
        $this->curl = self::createExercise($this->coach, 'Curl');
        $this->week = $this->program($this->athlete);
        $this->day = $this->day($this->week, $this->bench);
    }

    public function testEachWeekHasItsHeaviestLoadAndItsVolumeWithoutTheWarmups(): void
    {
        // Monday and Sunday of one week, then a week off, then the Monday after.
        self::logSession($this->day, '2026-06-01 10:00', [[10, '80'], [8, '82.5']], warmups: [[10, '200']]);
        self::logSession($this->day, '2026-06-07 23:30', [[5, '85'], [12, 'PDC']]);
        self::logSession($this->day, '2026-06-15 00:10', [[10, '90']]);

        $chart = $this->build()->chart;

        self::assertNotNull($chart);
        self::assertSame(
            [['2026-06-01', '85', 1885.0], ['2026-06-15', '90', 900.0]],
            array_map(static fn (ProgressWeek $week): array => [$week->monday->format('Y-m-d'), $week->topLoad->value, $week->volume], $chart->weeks),
        );
        // The week without a session keeps its place on the time axis.
        self::assertSame(3, $chart->span);
        self::assertSame([16.67, 83.33], array_column($chart->weeks, 'x'));
        self::assertSame([84.0, 90.0], [min($chart->loadScale->ticks), max($chart->loadScale->ticks)]);
        self::assertSame(0.0, min($chart->volumeScale->ticks));
        self::assertSame('16.67,83.33 83.33,0', $chart->linePoints());
        self::assertFalse($chart->truncated);
    }

    public function testTheSessionsAreListedTheLatestFirst(): void
    {
        self::logSession($this->day, '2026-06-01 10:00', [[10, '80'], [8, '82.5'], [6, 'PDC']], warmups: [[10, '200']]);
        self::logSession($this->day, '2026-06-08 10:00', [[12, 'PDC']]);

        self::assertSame(
            [['2026-06-08', 1, null, null], ['2026-06-01', 3, '82.5', 1460.0]],
            array_map(static fn (ProgressSession $row): array => [$row->session->getStartedAt()->format('Y-m-d'), \count($row->sets), $row->topLoad?->value, $row->volume], $this->build()->sessions),
        );
    }

    public function testLoadsOfBothUnitsAreComparedAndGivenInTheViewersUnit(): void
    {
        // 200 lb is 90.7 kg: heavier than 90 kg.
        self::logSession($this->day, '2026-06-01 10:00', [[1, '90']]);
        self::logSession($this->day, '2026-06-02 10:00', [[10, '200']], unit: WeightUnit::Lb);

        $kg = $this->build(WeightUnit::Kg)->chart;
        $lb = $this->build(WeightUnit::Lb)->chart;

        self::assertSame(['90.7', 997.0], [$kg?->lastWeek()->topLoad->in(WeightUnit::Kg), $kg?->lastWeek()->volume]);
        self::assertSame(['200', 2198.0], [$lb?->lastWeek()->topLoad->in(WeightUnit::Lb), $lb?->lastWeek()->volume]);
        self::assertGreaterThan(200.0, max($lb->loadScale->ticks ?? [0.0]));
    }

    public function testOnlyTheAthletesCompletedSessionsOfTheExerciseCount(): void
    {
        self::logSession($this->day, '2026-06-01 10:00', [[10, '80']]);
        self::logSession($this->day, '2026-06-08 10:00', [[10, '100']], completed: false);
        self::logSession($this->day($this->week, $this->curl), '2026-06-09 10:00', [[10, '30']]);
        $other = self::createUser('other@exercise-progress.test', [User::ROLE_ATHLETE]);
        self::logSession($this->day($this->program($other), $this->bench), '2026-06-10 10:00', [[10, '120']]);

        $progress = $this->build();

        self::assertCount(1, $progress->sessions);
        self::assertSame('80', $progress->chart?->lastWeek()->topLoad->value);
    }

    public function testAnExerciseWithoutANumericLoadHasSessionsButNoChart(): void
    {
        self::logSession($this->day, '2026-06-01 10:00', [[10, 'PDC']]);

        $progress = $this->build();

        self::assertCount(1, $progress->sessions);
        self::assertNull($progress->chart);
    }

    public function testAFailedAttemptIsNoTopLoad(): void
    {
        self::logSession($this->day, '2026-06-01 10:00', [[5, '100'], [0, '120']]);
        self::logSession($this->day, '2026-06-08 10:00', [[0, '120']]);

        $progress = $this->build();

        self::assertSame([null, '100'], array_map(static fn (ProgressSession $row): ?string => $row->topLoad?->value, $progress->sessions));
        self::assertCount(1, $progress->chart->weeks ?? []);
        self::assertSame(500.0, $progress->chart?->lastWeek()->volume);
    }

    public function testTheChartKeepsTheLastYear(): void
    {
        self::logSession($this->day, '2025-06-02 10:00', [[10, '60']]);
        self::logSession($this->day, '2025-06-09 10:00', [[10, '70']]);
        self::logSession($this->day, '2026-06-01 10:00', [[10, '80']]);

        $progress = $this->build();

        self::assertCount(3, $progress->sessions);
        self::assertTrue($progress->chart?->truncated);
        self::assertSame(ExerciseProgressProvider::MAX_WEEKS, $progress->chart->span);
        self::assertSame('70', $progress->chart->firstWeek()->topLoad->value);
        self::assertFalse($progress->chart->hasDots());
    }

    public function testTheExercisesAreThoseWithWorkSetsInACompletedSessionTheLastDoneFirst(): void
    {
        self::logSession($this->day($this->week, $this->curl), '2026-06-08 10:00', [[10, '30']]);
        self::logSession($this->day, '2026-06-01 10:00', [[10, '80']]);
        self::logSession($this->day, '2026-06-02 10:00', [[10, '80']]);
        self::logSession($this->day($this->week, self::createExercise($this->coach, 'Warm-up only')), '2026-06-03 10:00', [], warmups: [[10, '20']]);
        self::logSession($this->day($this->week, self::createExercise($this->coach, 'Not finished')), '2026-06-04 10:00', [[10, '20']], completed: false);

        self::assertSame(
            [$this->curl->getId(), $this->bench->getId()],
            array_map(static fn (Exercise $exercise): ?int => $exercise->getId(), self::getContainer()->get(ExerciseProgressProvider::class)->exercises($this->athlete)),
        );
    }

    private function build(WeightUnit $unit = WeightUnit::Kg): ExerciseProgress
    {
        return self::getContainer()->get(ExerciseProgressProvider::class)->build($this->athlete, $this->bench, $unit);
    }

    private function program(User $athlete): ProgramWeek
    {
        $program = new Program($athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-06-01'));
        $week = $program->addWeek()->publish();
        $program->activate();
        $this->em->persist($program);
        $this->em->flush();

        return $week;
    }

    private function day(ProgramWeek $week, Exercise $exercise): ProgramDay
    {
        $day = $week->addDay($exercise->getNameEn() ?? 'Day');
        $day->addExercise($exercise)->getPrescription()->setSets(3)->setReps(6, 8);
        $this->em->flush();

        return $day;
    }
}
