<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\SetType;
use App\Enum\WeightUnit;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A set typed without a network, as assets/offline_sets.js sends it. $values are the fields of SetLogType, validated
 * by it; $unit is the profile unit when they were typed. $secondsAgo rather than a time: the phone's clock may be wrong.
 */
final readonly class OfflineSetData
{
    /**
     * @param array<string, mixed> $values the drops in a list, under "drops"
     */
    public function __construct(
        public int $exercise,
        public SetType $type,
        #[Assert\Positive]
        #[Assert\LessThan(100)]
        public int $number,
        #[Assert\PositiveOrZero]
        #[Assert\LessThan(31_536_000)]
        public int $secondsAgo,
        public WeightUnit $unit,
        public array $values,
    ) {
    }
}
