<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\Muscle;
use Doctrine\ORM\EntityManagerInterface;

/**
 * For WebTestCase/KernelTestCase: library exercises. Private ones go away with their owner
 * (CreatesUsers); global ones are named with self::GLOBAL_PREFIX and purged by purgeTestExercises().
 */
trait CreatesExercises
{
    private const string GLOBAL_PREFIX = '[test] ';

    private static function createExercise(?User $owner, string $nameEn, Muscle $muscle = Muscle::Chest, ?string $nameFr = null): Exercise
    {
        $exercise = (new Exercise($owner, $muscle))->setNameEn($nameEn)->setNameFr($nameFr);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($exercise);
        $em->flush();

        return $exercise;
    }

    private static function purgeTestExercises(): void
    {
        static::getContainer()->get(EntityManagerInterface::class)
            ->createQuery('DELETE FROM '.Exercise::class.' e WHERE e.owner IS NULL AND (e.nameEn LIKE :prefix OR e.nameFr LIKE :prefix)')
            ->setParameter('prefix', addcslashes(self::GLOBAL_PREFIX, '%_[]\\').'%')
            ->execute();
    }
}
