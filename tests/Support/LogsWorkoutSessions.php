<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\ProgramDay;
use App\Entity\WorkoutSession;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\ValueObject\Load;
use Doctrine\ORM\EntityManagerInterface;

/**
 * For WebTestCase/KernelTestCase: sessions with their sets, deleted with their program (CreatesUsers).
 */
trait LogsWorkoutSessions
{
    /**
     * A session of $day, an hour long, with sets on its first exercise; left in progress unless $completed.
     *
     * @param list<array{int, string}> $sets    reps and load of each work set (a load that isn't a number is a label)
     * @param list<array{int, string}> $warmups
     */
    private static function logSession(ProgramDay $day, string $startedAt, array $sets, array $warmups = [], WeightUnit $unit = WeightUnit::Kg, bool $completed = true): WorkoutSession
    {
        $start = new \DateTimeImmutable($startedAt);
        $session = WorkoutSession::start($day, 1, $start);
        foreach ([[SetType::Warmup, $warmups], [SetType::Work, $sets]] as [$type, $rows]) {
            foreach ($rows as $index => [$reps, $typed]) {
                $load = Load::tryFromInput($typed, $unit);
                $session->getExercises()[0]->logSet($type, $index + 1, $reps, $load, $load instanceof Load ? null : $typed, null, $start);
            }
        }
        if ($completed) {
            $session->finish($start->modify('+1 hour'));
        }

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($session);
        $em->flush();

        return $session;
    }
}
