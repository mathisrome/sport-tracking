<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\DayVolume;
use App\Dto\MuscleVolume;
use App\Entity\ProgramDay;
use App\Enum\Muscle;

/**
 * The volume recap of a program day (§2 "Volume / muscle", C3, A2): its prescribed sets per muscle and
 * their share of the day's total.
 *
 * Each exercise counts its sets once, on the muscle its prescription targets (the Excel's "Slot",
 * §5.4: the exercise's primary muscle unless the coach chose another), never on the exercise's
 * secondary muscles: the total is the day's number of sets and the shares add up to about 100 %, as in
 * the Excel. The exercises of a block (§5.6) count their sets normally: alternating them changes the
 * order, not the volume.
 */
final class MuscleVolumeCalculator
{
    public function forDay(ProgramDay $day): DayVolume
    {
        /** @var array<string, int> $sets */
        $sets = [];
        foreach ($day->getExercises() as $exercise) {
            $prescription = $exercise->getPrescription();
            $muscle = $prescription->getTargetMuscle()->value;
            $sets[$muscle] = ($sets[$muscle] ?? 0) + $prescription->getSets();
        }
        $total = array_sum($sets);
        $most = [] === $sets ? 0 : max($sets);

        $muscles = [];
        // In the enum's order first: muscles with as many sets keep that order (usort is stable).
        foreach (Muscle::cases() as $muscle) {
            $count = $sets[$muscle->value] ?? 0;
            if ($count > 0) {
                $muscles[] = new MuscleVolume($muscle, $count, (int) round(100 * $count / $total), (int) round(100 * $count / $most));
            }
        }
        usort($muscles, static fn (MuscleVolume $a, MuscleVolume $b): int => $b->sets <=> $a->sets);

        return new DayVolume($total, $muscles);
    }
}
