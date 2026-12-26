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
 * One set as the athlete types it (§7 "Série réalisée", App\Form\SetLogType): reps and load (RepsAndLoadData), the
 * RPE, the decimal comma accepted, and the drops done right after it, none on most sets. The RPE is optional,
 * unless $rpeRequired (App\Service\RpeRequirement), and always is on a warm-up set.
 */
final class SetLogData extends RepsAndLoadData
{
    public const int MAX_DROPS = 10;

    #[Assert\Regex(pattern: '/^(?:[1-9](?:[.,][05])?|10(?:[.,]0)?)$/', message: 'set_log.rpe_invalid')]
    public ?string $rpe = null;

    /** @var array<int, SetDropData> in the order performed; the keys are those of the form's rows, with gaps once one is removed */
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
        $rpe = $set->getRpe();
        $data->rpe = null === $rpe ? null : str_replace('.', $decimalSeparator, rtrim(rtrim($rpe, '0'), '.'));
        $data->drops = array_map(static fn (SetDrop $drop): SetDropData => SetDropData::fromSetDrop($drop, $unit, $decimalSeparator), $set->getDrops());

        return $data;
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
}
