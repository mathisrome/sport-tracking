<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PrescribedExerciseRow;
use App\Dto\PreviousPerformance;
use App\Dto\SessionReview;
use App\Dto\SessionReviewRow;
use App\Dto\SessionReviewSet;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Locale;
use App\Enum\SetChange;
use App\Enum\SetType;
use App\Repository\WellnessCheckInRepository;
use App\ValueObject\Load;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * A completed session as its athlete's coach reviews it (C4): how the athlete felt before it, then for each exercise the prescription, the
 * work sets, each compared with the same set number of the previous session the coach may read (PreviousSetsProvider, §5.8),
 * and the athlete's note.
 */
final readonly class SessionReviewProvider
{
    /**
     * Loads are compared in kg. One shown in the other unit is rounded to a tenth (Load::in()), so typing it
     * back after a unit switch may move it by half of that: no change (a plate weighs far more).
     */
    private const float KG_TOLERANCE = 0.05;

    public function __construct(
        private PreviousSetsProvider $previousSetsProvider,
        private LocaleSwitcher $localeSwitcher,
        private WellnessCheckInRepository $wellnessCheckInRepository,
    ) {
    }

    public function build(WorkoutSession $session, User $coach): SessionReview
    {
        $locale = Locale::resolve($this->localeSwitcher->getLocale());

        return new SessionReview(
            array_map(fn (SessionExercise $exercise): SessionReviewRow => $this->row($exercise, $coach, $locale), $session->getExercises()),
            $session->getDuration(),
            null !== $session->getDurationMinutes(),
            $this->wellnessCheckInRepository->findForSession($session),
        );
    }

    private function row(SessionExercise $exercise, User $coach, Locale $locale): SessionReviewRow
    {
        $sets = $exercise->getSetLogs(SetType::Work);
        $previous = [] === $sets ? null : $this->previousSetsProvider->getPreviousPerformance($exercise, $coach);

        return new SessionReviewRow(
            PrescribedExerciseRow::ofSession($exercise, $locale),
            $exercise->isSkipped(),
            array_map(fn (SetLog $set): SessionReviewSet => new SessionReviewSet($set, $this->change($set, $previous)), $sets),
            $previous?->date,
            $exercise->getAthleteNote(),
        );
    }

    /**
     * The load decides, then the reps at equal load, then the time at equal reps, when both sets have one; the same
     * label twice ("PDC") counts as an equal load.
     * Nothing says which of two labels weighs more, nor of a label and a number: no change then.
     */
    private function change(SetLog $set, ?PreviousPerformance $previous): ?SetChange
    {
        $before = $previous?->getSet($set->getSetNumber());
        if (!$before instanceof SetLog) {
            return null;
        }

        $load = $set->getLoad();
        $loadBefore = $before->getLoad();
        if ($load instanceof Load && $loadBefore instanceof Load) {
            $difference = $load->kg() - $loadBefore->kg();
            if (abs($difference) > self::KG_TOLERANCE) {
                return $difference > 0 ? SetChange::Up : SetChange::Down;
            }
        } elseif ($load instanceof Load || $loadBefore instanceof Load || !$this->isSameLabel($set, $before)) {
            return null;
        }

        return match ($set->getReps() <=> $before->getReps()) {
            1 => SetChange::Up,
            -1 => SetChange::Down,
            default => match (true) {
                $set->beatsTimeOf($before) => SetChange::Up,
                $before->beatsTimeOf($set) => SetChange::Down,
                default => SetChange::Equal,
            },
        };
    }

    private function isSameLabel(SetLog $set, SetLog $before): bool
    {
        return mb_strtolower($set->getLoadLabel() ?? '') === mb_strtolower($before->getLoadLabel() ?? '');
    }
}
