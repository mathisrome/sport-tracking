<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\PrescribedExerciseRow;
use App\Dto\SessionSetRow;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Locale;
use App\Enum\SetType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * A session to be played without a network (WorkoutSessionController::offline()): every block at once, moved through
 * by offline_player_controller.js, with its prescription and its set rows (SetLogForm). A few rows more than shown are
 * there, hidden, for the sets the athlete adds.
 */
#[AsTwigComponent]
final class OfflinePlayer
{
    /** Hidden rows by type: the page can't ask the server for another one. */
    private const array SPARE_ROWS = [SetType::Warmup->value => 1, SetType::Work->value => 3];

    public WorkoutSession $session;

    public function __construct(
        private readonly Security $security,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * The load's unit on this page, in which its sets will be stored even if the profile changes meanwhile.
     */
    public function getUnit(): string
    {
        $user = $this->security->getUser();

        return ($user instanceof User ? $user : $this->session->getAthlete())->getWeightUnit()->value;
    }

    public function getRow(SessionExercise $exercise): PrescribedExerciseRow
    {
        return PrescribedExerciseRow::ofSession($exercise, Locale::resolve($this->localeSwitcher->getLocale()));
    }

    /**
     * @return array<string, list<SessionSetRow>> the rows of $exercise by type, the spare ones last
     */
    public function getSetRows(SessionExercise $exercise): array
    {
        $rows = [];
        foreach (SetType::cases() as $type) {
            $rows[$type->value] = array_map(
                static fn (int $number): SessionSetRow => new SessionSetRow($type, $number),
                range(1, $exercise->countSetRows($type) + self::SPARE_ROWS[$type->value]),
            );
        }

        return $rows;
    }

    public function isSpare(SessionExercise $exercise, SessionSetRow $row): bool
    {
        return $row->number > $exercise->countSetRows($row->type);
    }
}
