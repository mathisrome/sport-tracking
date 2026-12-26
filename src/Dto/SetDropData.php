<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetDrop;
use App\Enum\WeightUnit;
use App\Util\BlankText;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\GroupSequenceProviderInterface;

/**
 * One drop of a drop set as the athlete types it (App\Form\SetDropType), with its set (SetLogData::$drops).
 * Checked once something is typed in it: a row left empty is no drop.
 */
#[Assert\GroupSequenceProvider]
final class SetDropData extends EffortData implements GroupSequenceProviderInterface
{
    public static function fromSetDrop(SetDrop $drop, WeightUnit $unit, string $decimalSeparator = '.'): self
    {
        $data = new self();
        $data->fill($drop, $unit, $decimalSeparator);

        return $data;
    }

    public function isEmpty(): bool
    {
        return null === $this->reps && null === BlankText::toNull($this->load) && null === BlankText::toNull($this->rpe);
    }

    /**
     * @return list<string>
     */
    public function getGroupSequence(): array
    {
        return $this->isEmpty() ? [] : ['SetDropData'];
    }
}
