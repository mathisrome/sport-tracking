<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WeightUnit;
use App\ValueObject\Load;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The load of a set (SetLog) or of one of its drops (SetDrop), kept as typed with its unit (MCD §4.3), or
 * replaced by a free label ("PDC", "1 noir + 2 rouges"). A unit only goes with a numeric load: a CHECK on each
 * table, declared in its migration.
 */
trait RecordsLoad
{
    /** @var numeric-string|null as typed (Load::$value), at most 4 digits and 3 decimals */
    // LOAD is a reserved word in MariaDB: quoted.
    #[ORM\Column(name: '`load`', type: Types::DECIMAL, precision: 7, scale: 3, nullable: true)]
    private ?string $load = null;

    #[ORM\Column(length: 2, nullable: true, enumType: WeightUnit::class)]
    private ?WeightUnit $loadUnit = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $loadLabel = null;

    /**
     * The numeric load in its own unit, null for a label or no load at all.
     */
    public function getLoad(): ?Load
    {
        return null === $this->load || !$this->loadUnit instanceof WeightUnit ? null : Load::tryFromInput($this->load, $this->loadUnit);
    }

    public function getLoadLabel(): ?string
    {
        return $this->loadLabel;
    }

    private function recordLoad(?Load $load, ?string $loadLabel): void
    {
        $this->load = $load?->value;
        $this->loadUnit = $load?->unit;
        $this->loadLabel = $load instanceof Load ? null : $loadLabel;
    }
}
