<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetDrop;
use App\Enum\WeightUnit;

/**
 * One drop of a drop set as the athlete types it (App\Form\SetDropType), with its set (SetLogData::$drops).
 */
final class SetDropData extends RepsAndLoadData
{
    public static function fromSetDrop(SetDrop $drop, WeightUnit $unit, string $decimalSeparator = '.'): self
    {
        $data = new self();
        $data->fill($drop, $unit, $decimalSeparator);

        return $data;
    }
}
