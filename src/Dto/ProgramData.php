<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Program;
use App\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * General information of a program (C3, App\Form\ProgramType, §7). A copy rather than the entity:
 * fields may be blank while being typed, and an invalid submission leaves the program untouched.
 * The athlete is chosen when the program is created only.
 */
final class ProgramData
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 100)]
    public ?string $name = null;

    #[Assert\NotNull]
    public ?User $athlete = null;

    public ?string $goal = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $startDate = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 52)]
    public ?int $plannedWeeks = 4;

    public static function fromProgram(Program $program): self
    {
        $data = new self();
        $data->name = $program->getName();
        $data->athlete = $program->getAthlete();
        $data->goal = $program->getGoal();
        $data->startDate = $program->getStartDate();
        $data->plannedWeeks = $program->getPlannedWeeks();

        return $data;
    }

    /**
     * Call once the data is valid.
     */
    public function applyTo(Program $program): void
    {
        $program
            ->setName((string) $this->name)
            ->setGoal($this->goal)
            ->setStartDate($this->startDate ?? $program->getStartDate())
            ->setPlannedWeeks($this->plannedWeeks ?? $program->getPlannedWeeks());
    }
}
