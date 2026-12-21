<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\MuscleVolume;
use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Service\MuscleVolumeCalculator;
use PHPUnit\Framework\TestCase;

/**
 * The volume recap of a program day (§2 "Volume / muscle", C3, A2): sets per target muscle and their
 * share of the day's sets, the exercises of a block counted normally (§5.6).
 */
final class MuscleVolumeCalculatorTest extends TestCase
{
    public function testADayWithABlockCountsEachSetOnceOnItsTargetMuscle(): void
    {
        $day = $this->day();
        // A + B: a superset, each exercise with its own sets.
        $press = $this->add($day, Muscle::Chest, 3);
        $row = $this->add($day, Muscle::Back, 3);
        $day->groupExercises([$press, $row], SetTechnique::Superset);
        $this->add($day, Muscle::Quadriceps, 4);
        // A chest exercise whose slot the coach set to the shoulders, with secondary muscles: only the slot counts.
        $this->add($day, Muscle::Chest, 2, [Muscle::Triceps])->getPrescription()->setTargetMuscle(Muscle::Shoulders);
        $this->add($day, Muscle::Chest, 2);

        $volume = new MuscleVolumeCalculator()->forDay($day);

        self::assertNotNull($press->getPrescription()->getGroupKey(), 'The first two exercises are a block.');
        self::assertSame(14, $volume->totalSets);
        self::assertFalse($volume->isEmpty());
        self::assertSame([
            ['chest', 5, 36, 100],
            ['quadriceps', 4, 29, 80],
            ['back', 3, 21, 60],
            ['shoulders', 2, 14, 40],
        ], $this->rows($volume->muscles));
    }

    public function testMusclesWithAsManySetsFollowTheMuscleOrder(): void
    {
        $day = $this->day();
        $this->add($day, Muscle::Biceps, 2);
        $this->add($day, Muscle::Chest, 2);
        $this->add($day, Muscle::Triceps, 4);

        $volume = new MuscleVolumeCalculator()->forDay($day);

        self::assertSame([['triceps', 4, 50, 100], ['chest', 2, 25, 50], ['biceps', 2, 25, 50]], $this->rows($volume->muscles));
    }

    public function testADayWithoutExercisesHasNoVolume(): void
    {
        $volume = new MuscleVolumeCalculator()->forDay($this->day());

        self::assertTrue($volume->isEmpty());
        self::assertSame(0, $volume->totalSets);
        self::assertSame([], $volume->muscles);
    }

    /**
     * @param list<Muscle> $secondaryMuscles
     */
    private function add(ProgramDay $day, Muscle $muscle, int $sets, array $secondaryMuscles = []): ProgramExercise
    {
        $exercise = new Exercise(null, $muscle)->setNameEn($muscle->value.' exercise')->setSecondaryMuscles($secondaryMuscles);
        $programExercise = $day->addExercise($exercise);
        $programExercise->getPrescription()->setSets($sets);

        return $programExercise;
    }

    private function day(): ProgramDay
    {
        $athlete = new User()->setEmail('athlete@muscle-volume.test');

        return new Program($athlete, $athlete, 'Split', new \DateTimeImmutable('today'))->addWeek()->addDay('Upper');
    }

    /**
     * @param list<MuscleVolume> $muscles
     *
     * @return list<array{string, int, int, int}> muscle, sets, share of the day, bar against the most worked
     */
    private function rows(array $muscles): array
    {
        return array_map(static fn (MuscleVolume $m): array => [$m->muscle->value, $m->sets, $m->percent, $m->scale], $muscles);
    }
}
