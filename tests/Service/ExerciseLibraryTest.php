<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\Muscle;
use App\Service\ExerciseLibrary;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * ExerciseLibrary stores and deletes exercises: the controller and the ExerciseForm component call
 * it instead of the EntityManager.
 */
final class ExerciseLibraryTest extends KernelTestCase
{
    use CreatesExercises;
    use CreatesUsers;

    private const string COACH = 'coach@exercise-library.test';

    protected function setUp(): void
    {
        self::bootKernel();
        self::createUser(self::COACH, [User::ROLE_COACH]);
    }

    protected function tearDown(): void
    {
        self::deleteUser(self::COACH);
        parent::tearDown();
    }

    public function testSaveStoresANewExercise(): void
    {
        $exercise = new Exercise($this->coach(), Muscle::Back)->setNameEn('Library save test');

        $this->library()->save($exercise);
        $id = $exercise->getId();
        $this->entityManager()->clear();

        self::assertNotNull($id);
        $stored = $this->entityManager()->find(Exercise::class, $id);
        self::assertInstanceOf(Exercise::class, $stored);
        self::assertSame('Library save test', $stored->getNameEn());
        self::assertSame(Muscle::Back, $stored->getPrimaryMuscle());
    }

    public function testSaveStoresAnEditedExercise(): void
    {
        $exercise = self::createExercise($this->coach(), 'Before');

        $this->library()->save($exercise->setNameEn('After'));
        $id = $exercise->getId();
        $this->entityManager()->clear();

        self::assertSame('After', $this->entityManager()->find(Exercise::class, $id)?->getNameEn());
    }

    public function testDeleteRemovesTheExercise(): void
    {
        $exercise = self::createExercise($this->coach(), 'Library delete test');
        $id = $exercise->getId();

        $this->library()->delete($exercise);
        $this->entityManager()->clear();

        self::assertNull($this->entityManager()->find(Exercise::class, $id));
    }

    private function coach(): User
    {
        $coach = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => self::COACH]);
        self::assertInstanceOf(User::class, $coach);

        return $coach;
    }

    private function library(): ExerciseLibrary
    {
        return self::getContainer()->get(ExerciseLibrary::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
