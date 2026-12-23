<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\SessionRound;
use App\Dto\SessionRoundStep;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Enum\SetType;

/**
 * The order in which the sets of a grouped block are performed (§5.6): round 1 is set 1 of each exercise,
 * round 2 is set 2… A round leaves out the exercises that have no set left, and a skipped exercise but for
 * the sets already logged.
 */
final class BlockRoundPlanner
{
    /**
     * @param list<SessionExercise> $exercises the block's exercises, in their order
     * @param array<int, int>       $shown     work rows shown at least, by exercise position (sets added on the screen)
     *
     * @return list<SessionRound>
     */
    public function rounds(array $exercises, array $shown = []): array
    {
        $order = [];
        $count = max([0, ...array_map(static fn (SessionExercise $e): int => self::countRows($e, $shown), $exercises)]);
        for ($number = 1; $number <= $count; ++$number) {
            foreach ($exercises as $exercise) {
                if ($number <= self::countRows($exercise, $shown)
                    && (!$exercise->isSkipped() || $exercise->getSetLog(SetType::Work, $number) instanceof SetLog)) {
                    $order[] = [$exercise, $number];
                }
            }
        }

        $steps = [];
        foreach ($order as $index => [$exercise, $number]) {
            $next = $order[$index + 1][0] ?? $exercise;
            $steps[$number][] = new SessionRoundStep($exercise, $number, $next === $exercise ? null : $next->getLetter());
        }

        return array_map(static fn (int $number, array $round): SessionRound => new SessionRound($number, $round), array_keys($steps), array_values($steps));
    }

    /**
     * @param array<int, int> $shown
     */
    private static function countRows(SessionExercise $exercise, array $shown): int
    {
        return $exercise->countSetRows(SetType::Work, $shown[$exercise->getPosition()] ?? 0);
    }
}
