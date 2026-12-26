<?php

declare(strict_types=1);

namespace App\Entity;

use App\ValueObject\Load;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A drop of a drop set (§5.5): the reps done right after its set, without rest, at a lighter load or none
 * ("PDC"). It belongs to that set rather than being one more SetLog: the set with its drops counts once, has one
 * RPE and one rest after it. Numbered from 1, in the order performed. Written by SetLog::recordDrops().
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'UNIQ_SET_DROP_POSITION', fields: ['setLog', 'position'])]
class SetDrop
{
    use RecordsLoad;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'drops')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SetLog $setLog;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $reps = 0;

    public function __construct(SetLog $setLog, int $position)
    {
        $this->setLog = $setLog;
        $this->position = $position;
    }

    public function record(int $reps, ?Load $load, ?string $loadLabel): void
    {
        $this->reps = $reps;
        $this->recordLoad($load, $loadLabel);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSetLog(): SetLog
    {
        return $this->setLog;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getReps(): int
    {
        return $this->reps;
    }
}
