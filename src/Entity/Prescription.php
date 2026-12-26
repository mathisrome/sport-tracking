<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Util\BlankText;
use App\Validator\ValidTempo;
use App\ValueObject\Tempo;
use App\ValueObject\WarmupSets;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the coach prescribes for one exercise of a day (§5.4), with its validation rules (§7).
 *
 * Embedded (columns prefixed "prescription_") in ProgramExercise and, later, copied into
 * SessionExercise when a session starts (MCD §1): one value object, one set of constraints, and
 * the copy is a plain clone.
 *
 * Reps are a range (repsMin – repsMax), a fixed value (repsMin only) or AMRAP (no reps at all).
 *
 * @phpstan-type PrescriptionValues array{targetMuscle: string, technique: string, groupKey: ?int, warmup: ?string, sets: int, repsMin: ?int, repsMax: ?int, amrap: bool, timed?: bool, tempo: ?string, restSeconds: int, percentRm: ?int, targetRpe: ?string, coachNotes: ?string}
 */
#[ORM\Embeddable]
class Prescription
{
    /** Muscle targeted by this slot (Excel "Slot"), defaults to the exercise's primary muscle. */
    #[ORM\Column(length: 20, enumType: Muscle::class)]
    private Muscle $targetMuscle;

    #[ORM\Column(length: 20, enumType: SetTechnique::class)]
    private SetTechnique $technique = SetTechnique::StraightSet;

    /** Shared by consecutive exercises of a day performed in alternation (APS, Bi Set…, §5.6). */
    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    private ?int $groupKey = null;

    /**
     * Number or range of warm-up sets ("2-3"), canonicalised by WarmupSets when valid; null = none. Checked by
     * PrescriptionType, not here: a free text stored before the range existed must not hold back its whole day.
     */
    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $warmup = null;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Range(notInRangeMessage: 'prescription.sets_range', min: 1, max: 10)]
    private int $sets = 1;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(notInRangeMessage: 'prescription.reps_range', min: 1, max: 200)]
    #[Assert\Expression('value !== null or this.isAmrap()', message: 'prescription.reps_required')]
    #[Assert\Expression('value === null or !this.isAmrap()', message: 'prescription.amrap_excludes_reps')]
    private ?int $repsMin = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(notInRangeMessage: 'prescription.reps_range', min: 1, max: 200)]
    #[Assert\Expression('value === null or !this.isAmrap()', message: 'prescription.amrap_excludes_reps')]
    #[Assert\Expression(
        'value === null or this.getRepsMin() === null or this.getRepsMin() <= value',
        message: 'prescription.reps_max_below_min',
    )]
    private ?int $repsMax = null;

    #[ORM\Column]
    private bool $amrap = false;

    /** Done as fast as possible: the athlete times each work set (SetLog::$durationSeconds). */
    #[ORM\Column(options: ['default' => false])]
    private bool $timed = false;

    /** A preset value or a notation, canonicalised by Tempo when valid. */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    #[ValidTempo]
    private ?string $tempo = null;

    /** Rest after this exercise; 0 = go straight to the next one (§5.6). */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Range(notInRangeMessage: 'prescription.rest_range', min: 0, max: 600)]
    private int $restSeconds = 0;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(notInRangeMessage: 'prescription.percent_rm_range', min: 1, max: 100)]
    private ?int $percentRm = null;

    /** @var numeric-string|null 1 to 10, by steps of 0.5 */
    #[ORM\Column(type: Types::DECIMAL, precision: 3, scale: 1, nullable: true)]
    #[Assert\Range(notInRangeMessage: 'prescription.rpe_range', min: 1, max: 10)]
    #[Assert\DivisibleBy(value: 0.5, message: 'prescription.rpe_step')]
    private ?string $targetRpe = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $coachNotes = null;

    public function __construct(Muscle $targetMuscle)
    {
        $this->targetMuscle = $targetMuscle;
    }

    /**
     * Its values as scalars, e.g. to undo a removal (fromArray()).
     *
     * @return PrescriptionValues
     */
    public function toArray(): array
    {
        return [
            'targetMuscle' => $this->targetMuscle->value,
            'technique' => $this->technique->value,
            'groupKey' => $this->groupKey,
            'warmup' => $this->warmup,
            'sets' => $this->sets,
            'repsMin' => $this->repsMin,
            'repsMax' => $this->repsMax,
            'amrap' => $this->amrap,
            'timed' => $this->timed,
            'tempo' => $this->tempo,
            'restSeconds' => $this->restSeconds,
            'percentRm' => $this->percentRm,
            'targetRpe' => $this->targetRpe,
            'coachNotes' => $this->coachNotes,
        ];
    }

    /**
     * @param PrescriptionValues $values from toArray()
     */
    public static function fromArray(array $values): self
    {
        $prescription = new self(Muscle::from($values['targetMuscle']));
        $prescription->technique = SetTechnique::from($values['technique']);
        $prescription->groupKey = $values['groupKey'];
        $prescription->warmup = $values['warmup'];
        $prescription->sets = $values['sets'];
        $prescription->repsMin = $values['repsMin'];
        $prescription->repsMax = $values['repsMax'];
        $prescription->amrap = $values['amrap'];
        $prescription->timed = $values['timed'] ?? false; // Missing from a removal kept by a page older than the field.
        $prescription->tempo = $values['tempo'];
        $prescription->restSeconds = $values['restSeconds'];
        $prescription->percentRm = $values['percentRm'];
        $prescription->setTargetRpe($values['targetRpe']);
        $prescription->coachNotes = $values['coachNotes'];

        return $prescription;
    }

    public function getTargetMuscle(): Muscle
    {
        return $this->targetMuscle;
    }

    public function setTargetMuscle(Muscle $targetMuscle): static
    {
        $this->targetMuscle = $targetMuscle;

        return $this;
    }

    public function getTechnique(): SetTechnique
    {
        return $this->technique;
    }

    public function setTechnique(SetTechnique $technique): static
    {
        $this->technique = $technique;

        return $this;
    }

    public function getGroupKey(): ?int
    {
        return $this->groupKey;
    }

    public function setGroupKey(?int $groupKey): static
    {
        $this->groupKey = $groupKey;

        return $this;
    }

    public function getWarmup(): ?string
    {
        return $this->warmup;
    }

    /**
     * Null without warm-up, or for a free text written before the range was checked ("2 light sets").
     */
    public function getWarmupSets(): ?WarmupSets
    {
        return null === $this->warmup ? null : WarmupSets::tryFromString($this->warmup);
    }

    /**
     * Stored canonicalised when valid ("2 à 3" → "2-3", "0" → no warm-up), as typed otherwise
     * (PrescriptionType reports it).
     */
    public function setWarmup(?string $warmup): static
    {
        $warmup = BlankText::toNull($warmup);
        $sets = null === $warmup ? null : WarmupSets::tryFromString($warmup);
        $this->warmup = match (true) {
            !$sets instanceof WarmupSets => $warmup,
            $sets->isNone() => null,
            default => (string) $sets,
        };

        return $this;
    }

    public function getSets(): int
    {
        return $this->sets;
    }

    public function setSets(int $sets): static
    {
        $this->sets = $sets;

        return $this;
    }

    public function getRepsMin(): ?int
    {
        return $this->repsMin;
    }

    public function setRepsMin(?int $repsMin): static
    {
        $this->repsMin = $repsMin;

        return $this;
    }

    public function getRepsMax(): ?int
    {
        return $this->repsMax;
    }

    public function setRepsMax(?int $repsMax): static
    {
        $this->repsMax = $repsMax;

        return $this;
    }

    /**
     * Shortcut for a range ("8 - 12") or, with $max omitted, a fixed value ("100").
     */
    public function setReps(int $min, ?int $max = null): static
    {
        $this->amrap = false;
        $this->repsMin = $min;
        $this->repsMax = $max === $min ? null : $max;

        return $this;
    }

    public function isAmrap(): bool
    {
        return $this->amrap;
    }

    public function setAmrap(bool $amrap): static
    {
        $this->amrap = $amrap;

        return $this;
    }

    public function isTimed(): bool
    {
        return $this->timed;
    }

    public function setTimed(bool $timed): static
    {
        $this->timed = $timed;

        return $this;
    }

    public function getTempo(): ?Tempo
    {
        return null === $this->tempo ? null : Tempo::tryFromString($this->tempo);
    }

    /**
     * Stored canonicalised when valid ("3 - 1 - 1" → "3-1-1"), as typed otherwise so that
     * ValidTempo reports it.
     */
    public function setTempo(Tempo|string|null $tempo): static
    {
        if (\is_string($tempo) && null !== $tempo = BlankText::toNull($tempo)) {
            $tempo = Tempo::tryFromString($tempo) ?? $tempo;
        }

        $this->tempo = null === $tempo ? null : (string) $tempo;

        return $this;
    }

    public function getRestSeconds(): int
    {
        return $this->restSeconds;
    }

    public function setRestSeconds(int $restSeconds): static
    {
        $this->restSeconds = $restSeconds;

        return $this;
    }

    public function getPercentRm(): ?int
    {
        return $this->percentRm;
    }

    public function setPercentRm(?int $percentRm): static
    {
        $this->percentRm = $percentRm;

        return $this;
    }

    /**
     * @return numeric-string|null
     */
    public function getTargetRpe(): ?string
    {
        return $this->targetRpe;
    }

    /**
     * @param string|int|float|null $targetRpe "8", "8.5" or "8,5"
     */
    public function setTargetRpe(string|int|float|null $targetRpe): static
    {
        $targetRpe = \is_string($targetRpe) ? BlankText::toNull(str_replace(',', '.', $targetRpe)) : $targetRpe;
        // A non-numeric string is kept as-is for the Validator to report.
        $this->targetRpe = null === $targetRpe ? null : (string) $targetRpe;

        return $this;
    }

    public function getCoachNotes(): ?string
    {
        return $this->coachNotes;
    }

    public function setCoachNotes(?string $coachNotes): static
    {
        $this->coachNotes = BlankText::toNull($coachNotes);

        return $this;
    }
}
