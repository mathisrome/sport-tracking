<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\WellnessCheckIn;
use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;
use App\Util\BlankText;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * How the athlete feels before a session (A3, App\Form\WellnessCheckInType): a rating by
 * WellnessCriterion, a property each, and a note, all optional.
 */
final class WellnessCheckInData
{
    public ?WellnessRating $mood = null;

    public ?WellnessRating $sleep = null;

    public ?WellnessRating $energy = null;

    public ?WellnessRating $sorenessUpper = null;

    public ?WellnessRating $sorenessLower = null;

    public ?WellnessRating $nutrition = null;

    public ?WellnessRating $stress = null;

    public ?WellnessRating $motivation = null;

    #[Assert\Length(max: WellnessCheckIn::NOTE_MAX_LENGTH)]
    public ?string $note = null;

    public static function fromCheckIn(?WellnessCheckIn $checkIn): self
    {
        $data = new self();
        if (!$checkIn instanceof WellnessCheckIn) {
            return $data;
        }
        $data->mood = $checkIn->getRating(WellnessCriterion::Mood);
        $data->sleep = $checkIn->getRating(WellnessCriterion::Sleep);
        $data->energy = $checkIn->getRating(WellnessCriterion::Energy);
        $data->sorenessUpper = $checkIn->getRating(WellnessCriterion::SorenessUpper);
        $data->sorenessLower = $checkIn->getRating(WellnessCriterion::SorenessLower);
        $data->nutrition = $checkIn->getRating(WellnessCriterion::Nutrition);
        $data->stress = $checkIn->getRating(WellnessCriterion::Stress);
        $data->motivation = $checkIn->getRating(WellnessCriterion::Motivation);
        $data->note = $checkIn->getNote();

        return $data;
    }

    public function getRating(WellnessCriterion $criterion): ?WellnessRating
    {
        return match ($criterion) {
            WellnessCriterion::Mood => $this->mood,
            WellnessCriterion::Sleep => $this->sleep,
            WellnessCriterion::Energy => $this->energy,
            WellnessCriterion::SorenessUpper => $this->sorenessUpper,
            WellnessCriterion::SorenessLower => $this->sorenessLower,
            WellnessCriterion::Nutrition => $this->nutrition,
            WellnessCriterion::Stress => $this->stress,
            WellnessCriterion::Motivation => $this->motivation,
        };
    }

    /**
     * Nothing rated nor written: the same as passing the check-in.
     */
    public function isEmpty(): bool
    {
        return null === BlankText::toNull($this->note)
            && array_all(WellnessCriterion::cases(), fn (WellnessCriterion $criterion): bool => !$this->getRating($criterion) instanceof WellnessRating);
    }
}
