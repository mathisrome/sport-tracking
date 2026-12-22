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
use App\ValueObject\ChartScale;
use App\ValueObject\Load;

/**
 * How an athlete progresses on an exercise (A7): the heaviest load and the volume of each calendar week
 * (from Monday), and the sessions behind them. Like the records, only the work sets of completed
 * sessions count. The volume is reps × load: a set without a numeric load ("PDC", a band) has none.
 * Rights are checked by the caller.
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
     * The exercises $athlete has a progression on, the last one done first.
     *
     * @return list<Exercise>
     */
    public function exercises(User $athlete): array
    {
        return $this->exerciseRepository->findCompletedBy($athlete);
    }

    /**
     * $unit is the viewer's: volumes and scales are given in it.
     */
    public function build(User $athlete, Exercise $exercise, WeightUnit $unit): ExerciseProgress
    {
        /** @var array<int, non-empty-list<SetLog>> $setsBySession */
        $setsBySession = [];
        foreach ($this->setLogRepository->findCompletedWorkSets($athlete, $exercise) as $set) {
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
        $span = $this->weeksBetween($first, $last) + 1;

        $weeks = [];
        foreach ($shown as $monday => $sets) {
            $topLoad = $this->topLoad($sets);
            if ($topLoad instanceof Load) {
                $weeks[] = [new \DateTimeImmutable($monday), $topLoad, (float) $topLoad->in($unit), $this->volume($sets, $unit) ?? 0.0];
            }
        }
        \assert([] !== $weeks);

        $loads = array_column($weeks, 2);
        $loadScale = ChartScale::around(min($loads), max($loads));
        $volumeScale = ChartScale::fromZero(max(array_column($weeks, 3)));

        return new ProgressChart(
            array_map(fn (array $week): ProgressWeek => new ProgressWeek(
                $week[0],
                $week[1],
                $week[3],
                round(100 * ($this->weeksBetween($first, $week[0]) + 0.5) / $span, 2),
                $loadScale->percent($week[2]),
                $volumeScale->percent($week[3]),
            ), $weeks),
            $span,
            $loadScale,
            $volumeScale,
            \count($shown) < \count($setsByWeek),
        );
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
