<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetLog;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Util\BlankText;
use App\ValueObject\Load;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One set as the athlete types it (§7 "Série réalisée", App\Form\SetLogType): reps, a load that is
 * either a number in the profile unit ("82,5") or a free label ("PDC"), and the RPE, the decimal
 * comma accepted. The load is required ("PDC" for bodyweight); the RPE is
 * optional, unless $rpeRequired (App\Service\RpeRequirement), and always is on a warm-up set. So is the
 * time of a set done against the clock, in minutes and seconds.
 */
final class SetLogData
{
    /** Looks like a number (digits, separators, a sign): then it has to be a valid load, never a label. */
    private const string NUMERIC_PATTERN = '/^[\d\s.,+-]+$/';

    #[Assert\NotNull(message: 'set_log.reps_required')]
    #[Assert\Range(notInRangeMessage: 'set_log.reps_range', min: 0, max: 200)]
    public ?int $reps = null;

    #[Assert\NotBlank(message: 'set_log.load_required', normalizer: 'trim')]
    #[Assert\Length(max: 50)]
    public ?string $load = null;

    #[Assert\Regex(pattern: '/^(?:[1-9](?:[.,][05])?|10(?:[.,]0)?)$/', message: 'set_log.rpe_invalid')]
    public ?string $rpe = null;

    #[Assert\Range(notInRangeMessage: 'set_log.minutes_range', min: 0, max: 99)]
    public ?int $minutes = null;

    #[Assert\Range(notInRangeMessage: 'set_log.seconds_range', min: 0, max: 59)]
    public ?int $seconds = null;

    public function __construct(
        public readonly SetType $type = SetType::Work,
        private readonly bool $rpeRequired = false,
    ) {
    }

    /**
     * The values of an already logged set, the load in $unit (the athlete's profile unit, in which a
     * correction is saved): as typed in that unit, converted otherwise.
     */
    public static function fromSetLog(SetLog $set, WeightUnit $unit, string $decimalSeparator = '.', bool $rpeRequired = false): self
    {
        $data = new self($set->getType(), $rpeRequired);
        $data->reps = $set->getReps();
        $load = $set->getLoad();
        $data->load = $load instanceof Load ? str_replace('.', $decimalSeparator, $load->in($unit)) : $set->getLoadLabel();
        $rpe = $set->getRpe();
        $data->rpe = null === $rpe ? null : str_replace('.', $decimalSeparator, rtrim(rtrim($rpe, '0'), '.'));
        $duration = $set->getDurationSeconds();
        if (null !== $duration) {
            $data->minutes = intdiv($duration, 60);
            $data->seconds = $duration % 60;
        }

        return $data;
    }

    /**
     * A numeric load, in $unit; null for a label or no load.
     */
    public function toLoad(WeightUnit $unit): ?Load
    {
        $load = BlankText::toNull($this->load);

        return null === $load ? null : Load::tryFromInput($load, $unit);
    }

    /**
     * The free label ("PDC"), when the load is no number.
     */
    public function loadLabel(): ?string
    {
        $load = BlankText::toNull($this->load);

        return null !== $load && self::isLoadLabel($load) ? $load : null;
    }

    /**
     * Whether a typed load is a label ("PDC") rather than a number, valid or not ("82,5", "-5").
     */
    public static function isLoadLabel(string $load): bool
    {
        $load = BlankText::toNull($load);

        return null !== $load && 1 !== preg_match(self::NUMERIC_PATTERN, $load);
    }

    /**
     * @return numeric-string|null "8.5" for "8,5"
     */
    public function rpeValue(): ?string
    {
        $rpe = BlankText::toNull($this->rpe);
        if (null === $rpe || !is_numeric($rpe = str_replace(',', '.', $rpe))) {
            return null;
        }

        return $rpe;
    }

    /**
     * The time typed, null without one: a field left empty counts for 0 when the other is filled.
     */
    public function durationSeconds(): ?int
    {
        return null === $this->minutes && null === $this->seconds ? null : 60 * ($this->minutes ?? 0) + ($this->seconds ?? 0);
    }

    #[Assert\Callback]
    public function validateDuration(ExecutionContextInterface $context): void
    {
        if (0 === $this->durationSeconds()) {
            $context->buildViolation('set_log.duration_zero')->atPath('seconds')->addViolation();
        }
    }

    public function isRpeRequired(): bool
    {
        return $this->rpeRequired && SetType::Work === $this->type;
    }

    #[Assert\Callback]
    public function validateRpe(ExecutionContextInterface $context): void
    {
        if ($this->isRpeRequired() && null === BlankText::toNull($this->rpe)) {
            $context->buildViolation('set_log.rpe_required')->atPath('rpe')->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateLoad(ExecutionContextInterface $context): void
    {
        $load = BlankText::toNull($this->load);
        if (null !== $load && !self::isLoadLabel($load) && !Load::tryFromInput($load, WeightUnit::Kg) instanceof Load) {
            $context->buildViolation('set_log.load_invalid')->atPath('load')->addViolation();
        }
    }
}
