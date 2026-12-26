<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\SessionReviewRow;
use App\Dto\SessionReviewSet;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetChange;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Service\SessionReviewProvider;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Load;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * C4 · The coach's review of a session (#33): each work set against the same one last time, and the
 * session's stats, warm-ups excluded.
 */
final class SessionReviewProviderTest extends KernelTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesUsers;

    private EntityManagerInterface $em;
    private User $coach;
    private ProgramDay $day;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        // Deleting the users (on re-creation) deletes their programs, sessions and the coach's exercises.
        $this->coach = self::createUser('coach@session-review.test', [User::ROLE_COACH]);
        $athlete = self::createUser('athlete@session-review.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $athlete);
        $program = new Program($athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-06-01'));
        $this->day = $program->addWeek()->publish()->addDay('Haut du corps');
        $this->day->addExercise(self::createExercise($this->coach, 'Bench Press'))->getPrescription()->setSets(3)->setReps(6, 8);
        $this->day->addExercise(self::createExercise($this->coach, 'Curl', Muscle::Biceps))->getPrescription()->setSets(2)->setReps(12);
        $program->activate();
        $this->em->persist($program);
        $this->em->flush();
    }

    public function testALabelLoadIsComparedWithTheSameLabelOnly(): void
    {
        $this->session('2026-06-01 10:00', [[10, 'PDC'], [10, 'PDC'], [10, '1 noir']]);
        $session = $this->session('2026-06-08 10:00', [[12, 'pdc'], [8, 'PDC + 10'], [10, '1 noir + 1 rouge']]);

        self::assertSame([1 => SetChange::Up, 2 => null, 3 => null], $this->changes($this->row($session)));
    }

    public function testEachSetIsComparedOnItsLoadThenOnItsReps(): void
    {
        $this->session('2026-06-01 10:00', [
            [8, '80'], [8, '80'], [8, '80'], [8, '80'], [8, '80'],
            [10, 'PDC'], [10, 'PDC'], [10, 'PDC'], [10, 'PDC'], [10, '10'],
        ], warmups: [[10, '40']]);
        $session = $this->session('2026-06-08 10:00', [
            [6, '82.5'], [12, '77.5'], [9, '80'], [7, '80'], [8, '80'],
            [11, 'PDC'], [9, 'PDC'], [10, 'PDC'], [10, '10'], [10, 'PDC'], [8, '80'],
        ], warmups: [[10, '50']]);

        $row = $this->row($session);

        self::assertSame([
            1 => SetChange::Up, // Heavier, fewer reps.
            2 => SetChange::Down, // Lighter, more reps.
            3 => SetChange::Up,
            4 => SetChange::Down,
            5 => SetChange::Equal,
            6 => SetChange::Up, // Labels: the reps only.
            7 => SetChange::Down,
            8 => SetChange::Equal,
            9 => null, // A label against a number: nothing to compare.
            10 => null,
            11 => null, // No eleventh set last time.
        ], $this->changes($row));
        self::assertSame('2026-06-01 11:00', $row->previousDate?->format('Y-m-d H:i'));
    }

    public function testAtEqualLoadAndRepsTheTimeDecidesWhenBothSetsHaveOne(): void
    {
        $this->session('2026-06-01 10:00', [[100, 'PDC', null, 280], [100, 'PDC', null, 280], [100, 'PDC', null, 280], [100, 'PDC']]);
        $session = $this->session('2026-06-08 10:00', [[100, 'PDC', null, 270], [100, 'PDC', null, 290], [110, 'PDC', null, 300], [100, 'PDC', null, 270]]);

        self::assertSame(
            [1 => SetChange::Up, 2 => SetChange::Down, 3 => SetChange::Up, 4 => SetChange::Equal],
            $this->changes($this->row($session)),
        );
    }

    public function testLoadsAreComparedInKilogramsSoAUnitSwitchIsNoChange(): void
    {
        $this->session('2026-06-01 10:00', [[8, '80'], [8, '82.5'], [8, '82.5'], [8, '80']]);
        // 176.4 lb is 80 kg as shown in pounds (80.01 kg); 182 lb = 82.55 kg, 181.5 lb = 82.33 kg.
        $session = $this->session('2026-06-08 10:00', [[8, '176.4'], [8, '182'], [8, '181.5'], [9, '176.4']], unit: WeightUnit::Lb);

        self::assertSame(
            [1 => SetChange::Equal, 2 => SetChange::Up, 3 => SetChange::Down, 4 => SetChange::Up],
            $this->changes($this->row($session)),
        );
    }

    public function testAnOldSessionIsComparedWithTheOneBeforeItNotALaterOne(): void
    {
        $first = $this->session('2026-06-01 10:00', [[8, '80']]);
        $second = $this->session('2026-06-08 10:00', [[8, '82.5']]);
        $this->session('2026-06-15 10:00', [[8, '90']]);

        self::assertSame([1 => SetChange::Up], $this->changes($this->row($second)));
        // The first time: no indicator, no date.
        self::assertSame([1 => null], $this->changes($this->row($first)));
        self::assertNull($this->row($first)->previousDate);
    }

    public function testTheStatsCountTheWorkSetsOfEveryExercise(): void
    {
        $session = $this->session('2026-06-01 10:00', [[8, '80', '8'], [7, '80', '8.5'], [6, '80', null]], warmups: [[12, '40', '5']]);
        $curl = $session->getExercises()[1];
        $this->log($curl, SetType::Work, [[12, 'PDC', '8.5']], WeightUnit::Kg);
        $this->em->flush();

        $review = self::getContainer()->get(SessionReviewProvider::class)->build($session, $this->coach);

        self::assertSame(4, $review->getSetCount());
        self::assertSame(33, $review->getRepCount());
        // (8 + 8.5 + 8.5) / 3, the set without an RPE left out.
        self::assertSame(8.3, $review->getAverageRpe());
        self::assertSame(3, $review->getRatedSetCount());
        self::assertSame(60, $review->durationMinutes);
        self::assertFalse($review->durationCorrected);
        $session->recordFeedback(null, 45, null);
        $corrected = self::getContainer()->get(SessionReviewProvider::class)->build($session, $this->coach);
        self::assertSame([45, true], [$corrected->durationMinutes, $corrected->durationCorrected]);
        self::assertSame(['A', 'B'], array_map(static fn (SessionReviewRow $row): string => $row->exercise->letter, $review->rows));
    }

    public function testASkippedExerciseWithoutAnySetHasNoStatsNorComparison(): void
    {
        $this->session('2026-06-01 10:00', [[8, '80']]);
        $session = $this->session('2026-06-08 10:00', [], warmups: [[12, '40', '5']]);
        $session->getExercises()[0]->setSkipped(true)->setAthleteNote('Épaule douloureuse');
        $this->em->flush();

        $review = self::getContainer()->get(SessionReviewProvider::class)->build($session, $this->coach);

        self::assertSame([0, 0, null], [$review->getSetCount(), $review->getRepCount(), $review->getAverageRpe()]);
        self::assertSame([true, false], array_map(static fn (SessionReviewRow $row): bool => $row->skipped, $review->rows));
        self::assertSame(['Épaule douloureuse', null], array_map(static fn (SessionReviewRow $row): ?string => $row->note, $review->rows));
        self::assertSame([], $review->rows[0]->sets);
        self::assertNull($review->rows[0]->previousDate);
    }

    /**
     * A session of the day, completed an hour after $startedAt, with these sets on its first exercise.
     *
     * @param list<array{0: int, 1: string, 2?: numeric-string|null, 3?: int}> $work    reps, load (a number in $unit or a label), RPE and time in seconds
     * @param list<array{0: int, 1: string, 2?: numeric-string|null, 3?: int}> $warmups the same for the warm-up sets
     */
    private function session(string $startedAt, array $work, array $warmups = [], WeightUnit $unit = WeightUnit::Kg): WorkoutSession
    {
        $start = new \DateTimeImmutable($startedAt);
        $session = WorkoutSession::start($this->day, 1, $start);
        $this->log($session->getExercises()[0], SetType::Warmup, $warmups, $unit);
        $this->log($session->getExercises()[0], SetType::Work, $work, $unit);
        $session->finish($start->modify('+1 hour'));
        $this->em->persist($session);
        $this->em->flush();

        return $session;
    }

    /**
     * @param list<array{0: int, 1: string, 2?: numeric-string|null, 3?: int}> $sets
     */
    private function log(SessionExercise $exercise, SetType $type, array $sets, WeightUnit $unit): void
    {
        foreach ($sets as $index => $set) {
            $load = Load::tryFromInput($set[1], $unit);
            $exercise->logSet($type, $index + 1, $set[0], $load, $load instanceof Load ? null : $set[1], $set[2] ?? null, new \DateTimeImmutable(), $set[3] ?? null);
        }
    }

    private function row(WorkoutSession $session): SessionReviewRow
    {
        return self::getContainer()->get(SessionReviewProvider::class)->build($session, $this->coach)->rows[0];
    }

    /**
     * @return array<int, ?SetChange> by set number
     */
    private function changes(SessionReviewRow $row): array
    {
        $numbers = array_map(static fn (SessionReviewSet $set): int => $set->log->getSetNumber(), $row->sets);

        return array_combine($numbers, array_map(static fn (SessionReviewSet $set): ?SetChange => $set->change, $row->sets));
    }
}
