<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Enum\Muscle;
use App\Service\WorkoutDurationEstimator;
use PHPUnit\Framework\TestCase;

/**
 * The estimated duration of a program day (§6.2 A1): 45 s and the prescribed rest per set, to the nearest
 * 5 minutes.
 */
final class WorkoutDurationEstimatorTest extends TestCase
{
    public function testEachSetTakesItsTimeAndItsRest(): void
    {
        $day = $this->day();
        $this->add($day, 4, 180);
        $this->add($day, 3, 120);

        // 4 × 225 s + 3 × 165 s = 23 min 15 s, rounded up.
        self::assertSame(25, new WorkoutDurationEstimator()->minutes($day));
    }

    public function testABlockRestsOnlyWhereItIsPrescribed(): void
    {
        $day = $this->day();
        $day->groupExercises([$this->add($day, 3, 0), $this->add($day, 3, 120)]);

        // 3 × 45 s + 3 × 165 s = 10 min 30 s, rounded down.
        self::assertSame(10, new WorkoutDurationEstimator()->minutes($day));
    }

    public function testAVeryShortDayTakesTheSmallestEstimate(): void
    {
        $day = $this->day();
        $this->add($day, 1, 0);

        self::assertSame(5, new WorkoutDurationEstimator()->minutes($day));
    }

    public function testNoEstimateForADayWithoutExercises(): void
    {
        self::assertNull(new WorkoutDurationEstimator()->minutes($this->day()));
    }

    private function add(ProgramDay $day, int $sets, int $restSeconds): ProgramExercise
    {
        $programExercise = $day->addExercise(new Exercise(null, Muscle::Chest)->setNameEn('Press'));
        $programExercise->getPrescription()->setSets($sets)->setRestSeconds($restSeconds);

        return $programExercise;
    }

    private function day(): ProgramDay
    {
        $athlete = new User()->setEmail('athlete@workout-duration.test');

        return new Program($athlete, $athlete, 'Split', new \DateTimeImmutable('today'))->addWeek()->addDay('Upper');
    }
}
