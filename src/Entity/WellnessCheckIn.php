<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;
use App\Repository\WellnessCheckInRepository;
use App\Util\BlankText;
use Doctrine\ORM\Mapping as ORM;

/**
 * How an athlete felt before a session (§5.5, A3), for their coach to take into account: 0 or 1 by
 * session, none when it was passed. Every rating is optional.
 *
 * The session doesn't know it: Doctrine would read the inverse side of a 1–1 with one query for each
 * session of a list. Read it with WellnessCheckInRepository.
 *
 * Health data: the ratings and the note are encrypted in the database, no SQL can compare nor average them.
 */
#[ORM\Entity(repositoryClass: WellnessCheckInRepository::class)]
class WellnessCheckIn
{
    public const int NOTE_MAX_LENGTH = 2000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private WorkoutSession $session;

    #[ORM\Column(name: 'mood_encrypted', type: 'encrypted_integer', nullable: true, enumType: WellnessRating::class)]
    private ?WellnessRating $mood = null;

    #[ORM\Column(name: 'sleep_encrypted', type: 'encrypted_integer', nullable: true, enumType: WellnessRating::class)]
    private ?WellnessRating $sleep = null;

    #[ORM\Column(name: 'energy_encrypted', type: 'encrypted_integer', nullable: true, enumType: WellnessRating::class)]
    private ?WellnessRating $energy = null;

    #[ORM\Column(name: 'soreness_upper_encrypted', type: 'encrypted_integer', nullable: true, enumType: WellnessRating::class)]
    private ?WellnessRating $sorenessUpper = null;

    #[ORM\Column(name: 'soreness_lower_encrypted', type: 'encrypted_integer', nullable: true, enumType: WellnessRating::class)]
    private ?WellnessRating $sorenessLower = null;

    #[ORM\Column(name: 'nutrition_encrypted', type: 'encrypted_integer', nullable: true, enumType: WellnessRating::class)]
    private ?WellnessRating $nutrition = null;

    #[ORM\Column(name: 'stress_encrypted', type: 'encrypted_integer', nullable: true, enumType: WellnessRating::class)]
    private ?WellnessRating $stress = null;

    #[ORM\Column(name: 'motivation_encrypted', type: 'encrypted_integer', nullable: true, enumType: WellnessRating::class)]
    private ?WellnessRating $motivation = null;

    #[ORM\Column(name: 'note_encrypted', type: 'encrypted_text', nullable: true)]
    private ?string $note = null;

    public function __construct(WorkoutSession $session)
    {
        $this->session = $session;
    }

    public function rate(WellnessCriterion $criterion, ?WellnessRating $rating): static
    {
        match ($criterion) {
            WellnessCriterion::Mood => $this->mood = $rating,
            WellnessCriterion::Sleep => $this->sleep = $rating,
            WellnessCriterion::Energy => $this->energy = $rating,
            WellnessCriterion::SorenessUpper => $this->sorenessUpper = $rating,
            WellnessCriterion::SorenessLower => $this->sorenessLower = $rating,
            WellnessCriterion::Nutrition => $this->nutrition = $rating,
            WellnessCriterion::Stress => $this->stress = $rating,
            WellnessCriterion::Motivation => $this->motivation = $rating,
        };

        return $this;
    }

    public function setNote(?string $note): static
    {
        $this->note = BlankText::toNull($note);

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSession(): WorkoutSession
    {
        return $this->session;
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

    public function getNote(): ?string
    {
        return $this->note;
    }
}
