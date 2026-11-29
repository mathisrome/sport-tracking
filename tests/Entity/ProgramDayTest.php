<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Exercise;
use App\Entity\Prescription;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Enum\Muscle;
use PHPUnit\Framework\TestCase;

/**
 * C3 · The exercises of a day (§5.4): appended with the next letter, the target muscle taken from the
 * exercise, reordered (drag and drop, up / down) and removed with their letters recomputed.
 */
final class ProgramDayTest extends TestCase
{
    public function testAnAddedExerciseTakesTheNextLetterAndTargetsItsPrimaryMuscle(): void
    {
        $day = $this->day();
        $press = $day->addExercise($this->exercise('Chest Press', Muscle::Chest));
        $squat = $day->addExercise($this->exercise('Squat', Muscle::Quadriceps));

        self::assertSame(['A', 'B'], array_map(static fn (ProgramExercise $e): string => $e->getLetter(), $day->getOrderedExercises()));
        self::assertSame(Muscle::Chest, $press->getPrescription()->getTargetMuscle());
        self::assertSame(Muscle::Quadriceps, $squat->getPrescription()->getTargetMuscle());
    }

    public function testExercisesAreReorderedAndTheirLettersRecomputed(): void
    {
        $day = $this->day();
        [$a, $b, $c] = $this->addExercises($day, 'Press', 'Squat', 'Curl');

        $day->reorderExercises([$c, $a, $b]);
        self::assertSame(['Curl', 'Press', 'Squat'], $this->names($day));
        self::assertSame('A', $c->getLetter());
        self::assertSame('C', $b->getLetter());

        // Exercises left out keep their order after the given ones; others' exercises are ignored.
        $other = $this->day()->addExercise($this->exercise('Row', Muscle::Back));
        $day->reorderExercises([$b, $other]);
        self::assertSame(['Squat', 'Curl', 'Press'], $this->names($day));
        self::assertSame(1, $other->getPosition());
    }

    public function testAnExerciseMovesOnePlaceAndNotPastTheEnds(): void
    {
        $day = $this->day();
        [$a, , $c] = $this->addExercises($day, 'Press', 'Squat', 'Curl');

        $day->moveExercise($a, -1);
        $day->moveExercise($c, 1);
        self::assertSame(['Press', 'Squat', 'Curl'], $this->names($day), 'Nothing moves past either end.');

        $day->moveExercise($c, -1);
        self::assertSame(['Press', 'Curl', 'Squat'], $this->names($day));
    }

    public function testRemovingAnExerciseClosesTheGap(): void
    {
        $day = $this->day();
        [$a, , $c] = $this->addExercises($day, 'Press', 'Squat', 'Curl');

        $day->removeExercise($a);

        self::assertSame(['Squat', 'Curl'], $this->names($day));
        self::assertSame('B', $c->getLetter());
    }

    public function testARemovedExerciseIsPutBackAtItsLetterWithItsPrescription(): void
    {
        $day = $this->day();
        [, $b] = $this->addExercises($day, 'Press', 'Squat', 'Curl');
        $b->getPrescription()->setSets(5)->setReps(6, 8)->setTempo('control')->setTargetRpe('8,5')->setCoachNotes('Pieds');
        $snapshot = $b->getPrescription()->toArray();
        $day->removeExercise($b);

        $restored = $day->insertExercise($b->getExercise(), 2, Prescription::fromArray($snapshot));

        self::assertSame(['Press', 'Squat', 'Curl'], $this->names($day));
        self::assertSame('B', $restored->getLetter());
        self::assertEquals($b->getPrescription(), $restored->getPrescription());
        self::assertSame('C', $day->getOrderedExercises()[2]->getLetter());

        $day->insertExercise($b->getExercise(), 99, Prescription::fromArray($snapshot));
        self::assertSame(4, $day->getOrderedExercises()[3]->getPosition(), 'Past the end: appended.');
    }

    /**
     * @return list<ProgramExercise>
     */
    private function addExercises(ProgramDay $day, string ...$names): array
    {
        return array_values(array_map(fn (string $name): ProgramExercise => $day->addExercise($this->exercise($name, Muscle::Chest)), $names));
    }

    private function exercise(string $name, Muscle $muscle): Exercise
    {
        return (new Exercise(null, $muscle))->setNameEn($name);
    }

    private function day(): ProgramDay
    {
        $athlete = (new User())->setEmail('athlete@program-day.test');

        return (new Program($athlete, $athlete, 'Split', new \DateTimeImmutable('today')))->addWeek()->addDay('Upper');
    }

    /**
     * @return list<string>
     */
    private function names(ProgramDay $day): array
    {
        return array_map(static fn (ProgramExercise $e): string => (string) $e->getExercise()->getNameEn(), $day->getOrderedExercises());
    }
}
