<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Exercise;
use App\Exercise\ExerciseUsage;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Declares exercises as used without building a program around them. Real usage (ProgramExercise)
 * is covered by ProgramModelTest; switching the controller and voter tests to real programs would
 * let this stub go.
 *
 * Install it before anything asks whether an exercise is used: the container refuses to replace an
 * initialized service. With a WebTestCase client, call $client->disableReboot() first, a kernel
 * reboot would drop the stub.
 */
final class ExerciseUsageStub extends ExerciseUsage
{
    /** @var array<int, true> */
    private array $usedIds = [];

    public function __construct()
    {
        parent::__construct([]);
    }

    public static function install(ContainerInterface $container, Exercise ...$used): self
    {
        $stub = new self();
        $stub->markUsed(...$used);
        $container->set(ExerciseUsage::class, $stub);

        return $stub;
    }

    public function markUsed(Exercise ...$exercises): void
    {
        foreach ($exercises as $exercise) {
            $this->usedIds[(int) $exercise->getId()] = true;
        }
    }

    public function usedIds(iterable $exercises): array
    {
        $used = [];
        foreach ($exercises as $exercise) {
            if (isset($this->usedIds[(int) $exercise->getId()])) {
                $used[(int) $exercise->getId()] = true;
            }
        }

        return $used;
    }
}
