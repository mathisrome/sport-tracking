<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ExerciseProgress;
use App\Dto\ProgressChart;
use App\Dto\ProgressSession;
use App\Dto\ProgressWeek;
use App\Entity\Exercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Enum\WeightUnit;
use App\Repository\ExerciseRepository;
use App\Repository\SetLogRepository;
use App\ValueObject\Load;

/**
 * How an athlete progresses on an exercise (A7): the heaviest load and the volume of each calendar week
 * (from Monday), and the sessions behind them. Like the records, only the work sets of completed
 * sessions count. The volume is reps × load: a set without a numeric load ("PDC", a band) has none.
 * Rights are checked by the caller; $viewer, the athlete or their coach, decides which sessions count.
 */
final readonly class ExerciseProgressProvider
{
    /** A year: beyond, a week is too thin to read on a phone. */
    public const int MAX_WEEKS = 52;

    public function __construct(
        private ExerciseRepository $exerciseRepository,
        private SetLogRepository $setLogRepository,
    ) {
    }

    /**
     * The exercises $athlete has a progression on for $viewer, the last one done first.
     *
     * @return list<Exercise>
     */
    public function exercises(User $athlete, User $viewer): array
    {
        return $this->exerciseRepository->findCompletedBy($athlete, $viewer);
    }

    /**
     * $unit is $viewer's: volumes are given in it.
     */
    public function build(User $athlete, Exercise $exercise, User $viewer, WeightUnit $unit): ExerciseProgress
    {
        /** @var array<int, non-empty-list<SetLog>> $setsBySession */
        $setsBySession = [];
        foreach ($this->setLogRepository->findCompletedWorkSets($athlete, $exercise, $viewer) as $set) {
            $setsBySession[(int) $set->getSessionExercise()->getSession()->getId()][] = $set;
        }

        $sessions = array_map(fn (array $sets): ProgressSession => new ProgressSession(
            $sets[0]->getSessionExercise()->getSession(),
            $sets,
            $this->topLoad($sets),
            $this->volume($sets, $unit),
        ), array_values($setsBySession));

        return new ExerciseProgress(array_reverse($sessions), $this->chart($sessions, $unit));
    }

    /**
     * @param list<ProgressSession> $sessions the oldest first
     */
    private function chart(array $sessions, WeightUnit $unit): ?ProgressChart
    {
        /** @var array<string, non-empty-list<SetLog>> $setsByWeek */
        $setsByWeek = [];
        foreach ($sessions as $session) {
            if ($session->topLoad instanceof Load) {
                $monday = $session->session->getStartedAt()->modify('monday this week')->format('Y-m-d');
                $setsByWeek[$monday] = [...$setsByWeek[$monday] ?? [], ...$session->sets];
            }
        }
        if ([] === $setsByWeek) {
            return null;
        }

        $last = new \DateTimeImmutable(array_key_last($setsByWeek));
        $oldest = $last->modify(\sprintf('-%d weeks', self::MAX_WEEKS - 1))->format('Y-m-d');
        $shown = array_filter($setsByWeek, static fn (string $monday): bool => $monday >= $oldest, \ARRAY_FILTER_USE_KEY);
        $first = new \DateTimeImmutable((string) array_key_first($shown));

        $weeks = [];
        foreach ($shown as $monday => $sets) {
            $topLoad = $this->topLoad($sets);
            if ($topLoad instanceof Load) {
                $monday = new \DateTimeImmutable($monday);
                $weeks[] = new ProgressWeek($monday, $this->weeksBetween($first, $monday), $topLoad, $this->volume($sets, $unit) ?? 0.0);
            }
        }
        \assert([] !== $weeks);

        return new ProgressChart($weeks, \count($shown) < \count($setsByWeek));
    }

    private function weeksBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        // Rounded: a week with a clock change is an hour longer or shorter.
        return (int) round(($to->getTimestamp() - $from->getTimestamp()) / (7 * 86400));
    }

    /**
     * The heaviest load lifted at least once: a failed attempt (0 reps) isn't one.
     *
     * @param list<SetLog> $sets
     */
    private function topLoad(array $sets): ?Load
    {
        $top = null;
        foreach ($sets as $set) {
            $load = $set->getLoad();
            if ($load instanceof Load && $set->getReps() > 0 && (!$top instanceof Load || $load->kg() > $top->kg())) {
                $top = $load;
            }
        }

        return $top;
    }

    /**
     * @param list<SetLog> $sets
     */
    private function volume(array $sets, WeightUnit $unit): ?float
    {
        $kg = null;
        foreach ($sets as $set) {
            $load = $set->getLoad();
            if ($load instanceof Load) {
                $kg = ($kg ?? 0.0) + ($set->getReps() ?? 0) * $load->kg();
            }
        }

        return null === $kg ? null : round($unit->fromKg($kg));
    }
}
