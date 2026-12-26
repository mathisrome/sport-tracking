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
 * comma accepted. The load is required ("PDC" for bodyweight); the RPE is always optional.
 */
final class SetLogData
{
    /** Looks like a number (digits, separators, a sign): then it has to be a valid load, never a label. */
    private const string NUMERIC_PATTERN = '/^[\d\s.,+-]+$/';

    /** The loads accepted, for the browser (a form's `pattern`): a number Load takes, or a label. */
    public const string LOAD_HTML_PATTERN = ' *(\d *){1,4}([.,] *(\d *){1,3})?|.*[^\d\s.,+\-].*';

    public const string RPE_PATTERN = '(?:[1-9](?:[.,][05])?|10(?:[.,]0)?)';

    #[Assert\NotNull(message: 'set_log.reps_required')]
    #[Assert\Range(notInRangeMessage: 'set_log.reps_range', min: 0, max: 200)]
    public ?int $reps = null;

    #[Assert\NotBlank(message: 'set_log.load_required', normalizer: 'trim')]
    #[Assert\Length(max: 50)]
    public ?string $load = null;

    #[Assert\Regex(pattern: '/^'.self::RPE_PATTERN.'$/', message: 'set_log.rpe_invalid')]
    public ?string $rpe = null;

    public function __construct(
        public readonly SetType $type = SetType::Work,
    ) {
    }

    /**
     * The values of an already logged set, the load in $unit (the athlete's profile unit, in which a
     * correction is saved): as typed in that unit, converted otherwise.
     */
    public static function fromSetLog(SetLog $set, WeightUnit $unit, string $decimalSeparator = '.'): self
    {
        $data = new self($set->getType());
        $data->reps = $set->getReps();
        $load = $set->getLoad();
        $data->load = $load instanceof Load ? str_replace('.', $decimalSeparator, $load->in($unit)) : $set->getLoadLabel();
        $rpe = $set->getRpe();
        $data->rpe = null === $rpe ? null : str_replace('.', $decimalSeparator, rtrim(rtrim($rpe, '0'), '.'));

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

    #[Assert\Callback]
    public function validateLoad(ExecutionContextInterface $context): void
    {
        $load = BlankText::toNull($this->load);
        if (null !== $load && !self::isLoadLabel($load) && !Load::tryFromInput($load, WeightUnit::Kg) instanceof Load) {
            $context->buildViolation('set_log.load_invalid')->atPath('load')->addViolation();
        }
    }
}
