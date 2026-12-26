<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetDrop;
use App\Entity\SetLog;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Util\BlankText;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One set as the athlete types it (§7 "Série réalisée", App\Form\SetLogType): reps, load and RPE (EffortData), and
 * the drops done right after it, none on most sets. The RPE is optional, on the drops too, unless $rpeRequired
 * (App\Service\RpeRequirement), and always is on a warm-up set. So is the time of a set done against the clock,
 * in minutes and seconds.
 */
final class SetLogData extends EffortData
{
    public const int MAX_DROPS = 10;

    #[Assert\Range(notInRangeMessage: 'set_log.minutes_range', min: 0, max: 99)]
    public ?int $minutes = null;

    #[Assert\Range(notInRangeMessage: 'set_log.seconds_range', min: 0, max: 59)]
    public ?int $seconds = null;

    /** @var array<int, SetDropData> in the order performed, those left empty included; the keys are those of the form's rows, with gaps once one is removed */
    #[Assert\Valid]
    #[Assert\Count(max: self::MAX_DROPS)]
    public array $drops = [];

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
        $data->fill($set, $unit, $decimalSeparator);
        $duration = $set->getDurationSeconds();
        if (null !== $duration) {
            $data->minutes = intdiv($duration, 60);
            $data->seconds = $duration % 60;
        }
        $data->drops = array_map(static fn (SetDrop $drop): SetDropData => SetDropData::fromSetDrop($drop, $unit, $decimalSeparator), $set->getDrops());

        return $data;
    }

    /**
     * The drops done: a row left empty is none.
     *
     * @return list<SetDropData>
     */
    public function filledDrops(): array
    {
        return array_values(array_filter($this->drops, static fn (SetDropData $drop): bool => !$drop->isEmpty()));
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
        if (!$this->isRpeRequired()) {
            return;
        }
        if (null === BlankText::toNull($this->rpe)) {
            $context->buildViolation('set_log.rpe_required')->atPath('rpe')->addViolation();
        }
        foreach ($this->drops as $row => $drop) {
            if (!$drop->isEmpty() && null === BlankText::toNull($drop->rpe)) {
                $context->buildViolation('set_log.drop_rpe_required')->atPath(\sprintf('drops[%d].rpe', $row))->addViolation();
            }
        }
    }
}
