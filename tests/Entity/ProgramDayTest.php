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
use App\Enum\SetTechnique;
use PHPUnit\Framework\TestCase;

/**
 * C3 · The exercises of a day (§5.4): appended with the next letter, the target muscle taken from the
 * exercise, reordered (drag and drop, up / down) and removed with their letters recomputed; consecutive
 * ones grouped into blocks (§5.6) that stay consecutive whatever moves.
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
        $b->getPrescription()->setSets(5)->setReps(6, 8)->setTimed(true)->setTempo('control')->setTargetRpe('8,5')->setCoachNotes('Pieds');
        $snapshot = $b->getPrescription()->toArray();
        $day->removeExercise($b);

        $restored = $day->insertExercise($b->getExercise(), 2, Prescription::fromArray($snapshot));

        self::assertSame(['Press', 'Squat', 'Curl'], $this->names($day));
        self::assertSame('B', $restored->getLetter());
        self::assertEquals($b->getPrescription(), $restored->getPrescription());
        self::assertSame('C', $day->getOrderedExercises()[2]->getLetter());

        $day->insertExercise($b->getExercise(), 99, Prescription::fromArray($snapshot));
        self::assertSame(4, $day->getOrderedExercises()[3]->getPosition(), 'Past the end: appended.');

        unset($snapshot['timed']);
        self::assertFalse(Prescription::fromArray($snapshot)->isTimed(), 'Removed on a page older than the field.');
    }

    public function testConsecutiveExercisesAreGroupedIntoABlockAndUngrouped(): void
    {
        $day = $this->day();
        [$a, $b, $c, $d] = $this->addExercises($day, 'Press', 'Row', 'Hammer Curl', 'Overhead Extension');

        // C + D (the Excel's H + I): one block, the others alone.
        $day->groupExercises([$d, $c]);
        self::assertSame([['A'], ['B'], ['C', 'D']], $this->blocks($day));
        self::assertNotNull($c->getPrescription()->getGroupKey());
        self::assertNull($a->getPrescription()->getGroupKey());

        // B + C: B joins the whole block, a giant set.
        $day->groupExercises([$b, $c]);
        self::assertSame([['A'], ['B', 'C', 'D']], $this->blocks($day));

        // Out of its middle: the block is split, a block of one is no block.
        $day->ungroupExercise($c);
        self::assertSame([['A'], ['B'], ['C'], ['D']], $this->blocks($day));
        self::assertNull($b->getPrescription()->getGroupKey());

        $day->groupExercises([$a, $b]);
        $day->groupExercises([$c, $d]);
        self::assertSame([['A', 'B'], ['C', 'D']], $this->blocks($day), 'Two blocks side by side stay two blocks.');
        $day->ungroupExercise($b);
        self::assertSame([['A'], ['B'], ['C', 'D']], $this->blocks($day));
    }

    public function testAWholeBlockIsUngrouped(): void
    {
        $day = $this->day();
        [$a, $b, $c, $d] = $this->addExercises($day, 'Press', 'Row', 'Curl', 'Extension');
        $day->groupExercises([$a, $b]);
        $day->groupExercises([$b, $c]);
        $day->ungroupBlock($d);
        self::assertSame([['A', 'B', 'C'], ['D']], $this->blocks($day), 'An exercise alone: nothing to undo.');

        $day->ungroupBlock($b);
        self::assertSame([['A'], ['B'], ['C'], ['D']], $this->blocks($day));
        self::assertNull($a->getPrescription()->getGroupKey());
        self::assertNull($c->getPrescription()->getGroupKey());
    }

    public function testABlockTakesOneBlockTechnique(): void
    {
        $day = $this->day();
        [$a, $b, $c] = $this->addExercises($day, 'Press', 'Row', 'Curl');
        $day->groupExercises([$a, $b]);

        $day->setBlockTechnique($b, SetTechnique::Aps);
        self::assertSame(SetTechnique::Aps, $a->getPrescription()->getTechnique());
        self::assertSame(SetTechnique::Aps, $b->getPrescription()->getTechnique());
        self::assertSame(SetTechnique::StraightSet, $c->getPrescription()->getTechnique());

        foreach ([[$a, SetTechnique::TopSet], [$c, SetTechnique::Superset]] as [$exercise, $technique]) {
            try {
                $day->setBlockTechnique($exercise, $technique);
                self::fail(\sprintf('%s set on %s', $technique->value, $exercise->getLetter()));
            } catch (\DomainException) {
            }
        }
        self::assertSame(SetTechnique::Aps, $a->getPrescription()->getTechnique());
        self::assertSame(SetTechnique::StraightSet, $c->getPrescription()->getTechnique());
    }

    public function testABlockIsTypedWhenGroupedAndAnExerciseAloneKeepsNoBlockType(): void
    {
        $day = $this->day();
        [$a, $b, $c] = $this->addExercises($day, 'Press', 'Row', 'Curl');
        $c->getPrescription()->setTechnique(SetTechnique::DropSet);

        try {
            $day->groupExercises([$a, $b], SetTechnique::TopSet);
            self::fail('Grouped as a top set.');
        } catch (\DomainException) {
        }
        self::assertSame([['A'], ['B'], ['C']], $this->blocks($day));

        $day->groupExercises([$a, $b], SetTechnique::BiSet);
        self::assertSame([['A', 'B'], ['C']], $this->blocks($day));
        self::assertSame(SetTechnique::BiSet, $a->getPrescription()->getTechnique());
        self::assertSame(SetTechnique::BiSet, $b->getPrescription()->getTechnique());

        // Without a type, grouping keeps the techniques.
        $day->groupExercises([$b, $c]);
        self::assertSame(SetTechnique::DropSet, $c->getPrescription()->getTechnique());

        // Alone again: no block type left, other techniques kept.
        $day->ungroupBlock($a);
        self::assertSame(
            [SetTechnique::StraightSet, SetTechnique::StraightSet, SetTechnique::DropSet],
            array_map(static fn (ProgramExercise $e): SetTechnique => $e->getPrescription()->getTechnique(), [$a, $b, $c]),
        );
    }

    public function testNonConsecutiveExercisesAreNotGrouped(): void
    {
        $day = $this->day();
        [$a, , $c] = $this->addExercises($day, 'Press', 'Row', 'Curl');
        $other = $this->day()->addExercise($this->exercise('Squat', Muscle::Quadriceps));

        foreach ([[$a, $c], [$a], [$c, $other]] as $exercises) {
            try {
                $day->groupExercises($exercises);
                self::fail('Grouped: '.implode(', ', array_map(static fn (ProgramExercise $e): string => $e->getLetter(), $exercises)));
            } catch (\DomainException) {
            }
        }
        self::assertSame([['A'], ['B'], ['C']], $this->blocks($day));
    }

    public function testABlockStaysConsecutiveWhenExercisesMoveOrGo(): void
    {
        $day = $this->day();
        [$a, $b, $c, $d] = $this->addExercises($day, 'Press', 'Row', 'Curl', 'Extension');
        $day->groupExercises([$b, $c]);

        // An exercise alone jumps over a whole block instead of splitting it.
        $day->moveExercise($a, 1);
        self::assertSame(['Row', 'Curl', 'Press', 'Extension'], $this->names($day));
        self::assertSame([['A', 'B'], ['C'], ['D']], $this->blocks($day));
        $day->moveExercise($a, -1);
        self::assertSame(['Press', 'Row', 'Curl', 'Extension'], $this->names($day));

        // Within its block it moves with it; past its edge it leaves it.
        $day->moveExercise($c, -1);
        self::assertSame(['Press', 'Curl', 'Row', 'Extension'], $this->names($day));
        self::assertSame([['A'], ['B', 'C'], ['D']], $this->blocks($day));
        $day->moveExercise($b, 1);
        self::assertSame(['Press', 'Curl', 'Extension', 'Row'], $this->names($day));
        self::assertSame([['A'], ['B'], ['C'], ['D']], $this->blocks($day), 'A block of one is no block.');

        // Dropped between two exercises of a block, an exercise splits it.
        $day->groupExercises([$c, $d]);
        $day->reorderExercises([$a, $c, $b, $d]);
        self::assertSame([['A'], ['B'], ['C'], ['D']], $this->blocks($day));

        // Removed: the gap closes inside the block; one left is no block.
        $day->groupExercises([$a, $c]);
        $day->groupExercises([$c, $b]);
        $day->removeExercise($c);
        self::assertSame([['A', 'B'], ['C']], $this->blocks($day));
        $day->removeExercise($a);
        self::assertSame([['A'], ['B']], $this->blocks($day));
        self::assertNull($b->getPrescription()->getGroupKey());
    }

    /**
     * Letters of the day's exercises, by block.
     *
     * @return list<list<string>>
     */
    private function blocks(ProgramDay $day): array
    {
        return array_map(static fn (array $block): array => array_map(static fn (ProgramExercise $e): string => $e->getLetter(), $block), $day->getBlocks());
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
        return new Exercise(null, $muscle)->setNameEn($name);
    }

    private function day(): ProgramDay
    {
        $athlete = new User()->setEmail('athlete@program-day.test');

        return new Program($athlete, $athlete, 'Split', new \DateTimeImmutable('today'))->addWeek()->addDay('Upper');
    }

    /**
     * @return list<string>
     */
    private function names(ProgramDay $day): array
    {
        return array_map(static fn (ProgramExercise $e): string => (string) $e->getExercise()->getNameEn(), $day->getOrderedExercises());
    }
}
