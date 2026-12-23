<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PersonalRecord;
use App\Dto\PrescribedExerciseRow;
use App\Dto\SessionRecap;
use App\Dto\SessionRecapRow;
use App\Entity\Exercise;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\WorkoutSession;
use App\Enum\Locale;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Repository\SetLogRepository;
use App\ValueObject\Load;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The summary of a completed session (A5, A6): work sets by exercise against their prescription, duration and records.
 *
 * A record is kept simple: the heaviest work-set load of an exercise in the session (compared in kg,
 * whatever unit it was typed in), heavier than every work set of that library exercise in the athlete's
 * earlier completed sessions. Neither reps nor an estimated 1RM count, nor a label load ("PDC"); the
 * first time an exercise is done sets no record (nothing to beat).
 */
final readonly class SessionRecapProvider
{
    /** Below a gram: a load converted between kg and lb compares equal to itself. */
    private const float KG_EPSILON = 0.001;

    public function __construct(
        private SetLogRepository $setLogRepository,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    public function build(WorkoutSession $session): SessionRecap
    {
        $locale = Locale::resolve($this->localeSwitcher->getLocale());
        $exercises = $session->getExercises();
        $records = $this->records($session, $exercises);

        $rows = [];
        foreach ($exercises as $exercise) {
            $sets = $exercise->getSetLogs(SetType::Work);
            $record = $records[$exercise->getExercise()->getId()] ?? null;
            $rows[] = new SessionRecapRow(
                PrescribedExerciseRow::ofSession($exercise, $locale),
                $exercise->isSkipped(),
                $sets,
                null !== $record && \in_array($record->set, $sets, true) ? $record : null,
            );
        }

        $withoutRpe = array_map(
            static fn (array $block): int => array_sum(array_map(static fn (SessionExercise $exercise): int => \count($exercise->getSetsWithoutRpe()), $block)),
            $session->getBlocks(),
        );
        $firstWithoutRpe = array_find_key($withoutRpe, static fn (int $count): bool => $count > 0);

        return new SessionRecap(
            $rows,
            $session->getDuration(),
            null !== $session->getDurationMinutes(),
            array_sum($withoutRpe),
            null === $firstWithoutRpe ? null : $firstWithoutRpe + 1,
        );
    }

    /**
     * The record of each library exercise of the session that beat its previous best, by exercise id.
     *
     * @param list<SessionExercise> $exercises
     *
     * @return array<int, PersonalRecord>
     */
    private function records(WorkoutSession $session, array $exercises): array
    {
        /** @var array<int, SetLog> $best the heaviest work set of each library exercise in the session */
        $best = [];
        $library = [];
        foreach ($exercises as $exercise) {
            $id = (int) $exercise->getExercise()->getId();
            $library[$id] = $exercise->getExercise();
            foreach ($exercise->getSetLogs(SetType::Work) as $set) {
                $load = $set->getLoad();
                if ($load instanceof Load && (!isset($best[$id]) || $load->kg() > ($best[$id]->getLoad()?->kg() ?? 0.0))) {
                    $best[$id] = $set;
                }
            }
        }
        if ([] === $best) {
            return [];
        }

        $previous = $this->previousBest($session, array_values(array_intersect_key($library, $best)));
        $records = [];
        foreach ($best as $id => $set) {
            $load = $set->getLoad();
            if ($load instanceof Load && isset($previous[$id]) && $load->kg() > $previous[$id]->kg() + self::KG_EPSILON) {
                $records[$id] = new PersonalRecord($set, $previous[$id]);
            }
        }

        return $records;
    }

    /**
     * The heaviest earlier work-set load of each exercise, by exercise id.
     *
     * @param list<Exercise> $exercises
     *
     * @return array<int, Load>
     */
    private function previousBest(WorkoutSession $session, array $exercises): array
    {
        $previous = [];
        foreach ($this->setLogRepository->findBestLoadsBefore($session, $exercises) as $row) {
            $unit = $row['unit'] instanceof WeightUnit ? $row['unit'] : WeightUnit::from($row['unit']);
            $load = Load::tryFromInput($row['best'], $unit);
            $id = (int) $row['exercise'];
            if ($load instanceof Load && (!isset($previous[$id]) || $load->kg() > $previous[$id]->kg())) {
                $previous[$id] = $load;
            }
        }

        return $previous;
    }
}
