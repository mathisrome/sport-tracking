<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Enum\WorkoutSessionStatus;
use App\ValueObject\Load;
use PHPUnit\Framework\TestCase;

/**
 * A4 · Launching a day (§5.5): the session copies the prescription, so the coach's later changes never
 * alter it; it is played block by block (§5.6); its sets are logged one by one, and corrected; it ends
 * with "Fin de séance", then takes what the athlete felt (A5).
 */
final class WorkoutSessionTest extends TestCase
{
    public function testStartingCopiesTheDaysExercisesAndPrescriptionsInOrder(): void
    {
        $day = $this->day();
        $press = $day->addExercise($this->exercise('Chest Press', Muscle::Chest));
        $press->getPrescription()->setSets(3)->setReps(6, 8)->setTargetRpe('8,5')->setCoachNotes('Seat = 3');
        $squat = $day->addExercise($this->exercise('Squat', Muscle::Quadriceps));

        $session = WorkoutSession::start($day, 2, new \DateTimeImmutable('2026-12-05 10:00'));

        self::assertSame(WorkoutSessionStatus::InProgress, $session->getStatus());
        self::assertSame(2, $session->getProgramWeekNumber());
        self::assertSame($day->getWeek()->getProgram()->getAthlete(), $session->getAthlete());
        self::assertSame(['A', 'B'], array_map(static fn (SessionExercise $e): string => $e->getLetter(), $session->getExercises()));
        [$a, $b] = $session->getExercises();
        self::assertSame($press, $a->getSourceProgramExercise());
        self::assertSame($squat->getExercise(), $b->getExercise());
        self::assertSame($press->getPrescription()->toArray(), $a->getPrescription()->toArray());
        self::assertNotSame($press->getPrescription(), $a->getPrescription(), 'A copy, not the same object.');
    }

    public function testTheCoachChangingThePrescriptionAfterLaunchLeavesTheSessionAlone(): void
    {
        $day = $this->day();
        $press = $day->addExercise($this->exercise('Chest Press', Muscle::Chest));
        $press->getPrescription()->setSets(3)->setReps(6, 8)->setTargetRpe('8');
        $session = WorkoutSession::start($day, 1, new \DateTimeImmutable());

        $press->getPrescription()->setSets(5)->setReps(3)->setTargetRpe('9')->setCoachNotes('Heavier');
        $day->addExercise($this->exercise('Squat', Muscle::Quadriceps));

        $copy = $session->getExercises()[0]->getPrescription();
        self::assertSame([3, 6, 8, '8', null], [$copy->getSets(), $copy->getRepsMin(), $copy->getRepsMax(), $copy->getTargetRpe(), $copy->getCoachNotes()]);
        self::assertCount(1, $session->getExercises(), 'An exercise added afterwards is not in the session.');
    }

    public function testTheSessionIsPlayedBlockByBlockAndRemembersWhere(): void
    {
        $day = $this->day();
        $day->addExercise($this->exercise('Press', Muscle::Chest));
        $b = $day->addExercise($this->exercise('Row', Muscle::Back));
        $c = $day->addExercise($this->exercise('Curl', Muscle::Biceps));
        $day->groupExercises([$b, $c], SetTechnique::Superset);
        $session = WorkoutSession::start($day, 1, new \DateTimeImmutable());

        self::assertSame([['A'], ['B', 'C']], array_map(
            static fn (array $block): array => array_map(static fn (SessionExercise $e): string => $e->getLetter(), $block),
            $session->getBlocks(),
        ));
        self::assertSame(1, $session->getCurrentBlock());

        $session->goToBlock(2);
        self::assertSame(2, $session->getCurrentBlock());
        self::assertSame(['B', 'C'], array_map(static fn (SessionExercise $e): string => $e->getLetter(), $session->getCurrentBlockExercises()));

        $session->goToBlock(9);
        self::assertSame(2, $session->getCurrentBlock(), 'Kept within the blocks.');
        $session->goToBlock(0);
        self::assertSame(1, $session->getCurrentBlock());
    }

    public function testTheMinimumOfAWarmUpRangeIsAskedForTheRestIsAdded(): void
    {
        $day = $this->day();
        $prescription = $day->addExercise($this->exercise('Press', Muscle::Chest))->getPrescription();
        $rows = static function (?string $warmup) use ($day, $prescription): int {
            $prescription->setWarmup($warmup);

            return WorkoutSession::start($day, 1, new \DateTimeImmutable())->getExercises()[0]->countSetRows(SetType::Warmup);
        };

        self::assertSame(2, $rows('2-3'));
        self::assertSame(1, $rows('1'));
        self::assertSame(0, $rows('0-1'), 'Optional: nothing asked for.');
        self::assertSame(0, $rows(null));
        self::assertSame(0, $rows('2 light sets'), 'A free text written before the range was checked.');

        $prescription->setWarmup('2-3');
        $exercise = WorkoutSession::start($day, 1, new \DateTimeImmutable())->getExercises()[0];
        self::assertNull($exercise->getRemovableRow(SetType::Warmup), 'The two asked for stay.');
        self::assertSame(3, $exercise->getRemovableRow(SetType::Warmup, 3));
    }

    public function testSetsAreLoggedNumberedApartByTypeAndCorrected(): void
    {
        $day = $this->day();
        $day->addExercise($this->exercise('Press', Muscle::Chest));
        $exercise = WorkoutSession::start($day, 1, new \DateTimeImmutable())->getExercises()[0];
        $exercise->setSkipped(true);

        $exercise->logSet(SetType::Warmup, 1, 12, Load::fromInput('40', WeightUnit::Kg), null, null, new \DateTimeImmutable());
        $set = $exercise->logSet(SetType::Work, 1, 8, Load::fromInput('82,5', WeightUnit::Kg), 'ignored', '8.5', new \DateTimeImmutable());
        $exercise->logSet(SetType::Work, 2, 10, null, 'PDC', '9', new \DateTimeImmutable());

        self::assertFalse($exercise->isSkipped(), 'A logged set means the exercise is done after all.');
        self::assertCount(1, $exercise->getSetLogs(SetType::Warmup));
        self::assertCount(2, $exercise->getSetLogs(SetType::Work));
        self::assertSame(2, $exercise->getLastSetNumber(SetType::Work));
        self::assertSame('82.5', $set->getLoad()?->value);
        self::assertSame(WeightUnit::Kg, $set->getLoad()->unit);
        self::assertNull($set->getLoadLabel(), 'A numeric load has no label.');
        self::assertSame('PDC', $exercise->getSetLog(SetType::Work, 2)?->getLoadLabel());
        self::assertNull($exercise->getSetLog(SetType::Work, 2)->getLoad());

        $corrected = $exercise->logSet(SetType::Work, 1, 7, Load::fromInput('180', WeightUnit::Lb), null, '9', new \DateTimeImmutable());
        self::assertSame($set, $corrected, 'The same set, corrected.');
        self::assertSame([7, '180', WeightUnit::Lb, '9'], [$set->getReps(), $set->getLoad()?->value, $set->getLoad()?->unit, $set->getRpe()]);
        self::assertSame([1, 2], array_map(static fn (SetLog $s): int => $s->getSetNumber(), $exercise->getSetLogs(SetType::Work)), 'No new set.');
    }

    public function testFinishingCompletesOnceAndGivesTheElapsedMinutes(): void
    {
        $session = WorkoutSession::start($this->day(), 1, new \DateTimeImmutable('2026-12-05 10:00:00'));
        self::assertNull($session->getElapsedMinutes());
        self::assertNull($session->getDuration());

        $session->finish(new \DateTimeImmutable('2026-12-05 10:52:40'));
        self::assertTrue($session->isCompleted());
        self::assertFalse($session->isInProgress());
        self::assertSame(53, $session->getElapsedMinutes(), 'Rounded.');
        self::assertSame(53, $session->getDuration());

        $session->finish(new \DateTimeImmutable('2026-12-05 12:00'));
        self::assertEquals(new \DateTimeImmutable('2026-12-05 10:52:40'), $session->getFinishedAt(), 'The first end stays.');

        $quick = WorkoutSession::start($this->day(), 1, new \DateTimeImmutable('2026-12-05 10:00:00'));
        $quick->finish(new \DateTimeImmutable('2026-12-05 10:00:10'));
        self::assertSame(1, $quick->getElapsedMinutes(), 'At least 1 minute.');

        $abandoned = WorkoutSession::start($this->day(), 1, new \DateTimeImmutable('2026-12-05 10:00'))->abandon(new \DateTimeImmutable('2026-12-06 10:00'));
        $abandoned->finish(new \DateTimeImmutable('2026-12-06 11:00'));
        self::assertSame(WorkoutSessionStatus::Abandoned, $abandoned->getStatus(), 'Only a session in progress ends.');
    }

    public function testTheFeedbackIsOptionalAndTheCorrectedDurationWins(): void
    {
        $session = WorkoutSession::start($this->day(), 1, new \DateTimeImmutable('2026-12-05 10:00'));
        $session->finish(new \DateTimeImmutable('2026-12-05 11:00'));

        $session->recordFeedback(8, 45, "  Bonne séance\n ");
        self::assertSame([8, 45, 'Bonne séance', 45], [$session->getSessionRpe(), $session->getDurationMinutes(), $session->getAthleteNote(), $session->getDuration()]);

        $session->recordFeedback(null, null, '   ');
        self::assertSame([null, null, null, 60], [$session->getSessionRpe(), $session->getDurationMinutes(), $session->getAthleteNote(), $session->getDuration()]);
    }

    private function day(): ProgramDay
    {
        $athlete = new User()->setEmail('athlete@workout-session.test');

        return new Program($athlete, $athlete, 'Program', new \DateTimeImmutable('today'))->addWeek()->publish()->addDay('Upper');
    }

    private function exercise(string $name, Muscle $muscle): Exercise
    {
        return new Exercise(null, $muscle)->setNameEn($name);
    }
}
