<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Service\ProgramEditor;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * ProgramEditor stores what the ProgramDays and ProgramExerciseForm components edit: they call it
 * instead of the EntityManager.
 */
final class ProgramEditorTest extends KernelTestCase
{
    use CreatesExercises;
    use CreatesUsers;

    private const string COACH = 'coach@program-editor.test';

    protected function setUp(): void
    {
        self::bootKernel();
    }

    protected function tearDown(): void
    {
        self::deleteUser(self::COACH);
        parent::tearDown();
    }

    public function testSaveDayStoresTheDaysFields(): void
    {
        $day = $this->day();

        $this->editor()->saveDay($day->setName('Upper body')->setSuggestedWeekday(3));
        $id = $day->getId();
        $this->entityManager()->clear();

        $stored = $this->entityManager()->find(ProgramDay::class, $id);
        self::assertInstanceOf(ProgramDay::class, $stored);
        self::assertSame('Upper body', $stored->getName());
        self::assertSame(3, $stored->getSuggestedWeekday());
    }

    public function testSavePrescriptionStoresTheExercisesPrescription(): void
    {
        $day = $this->day();
        $exercise = $day->addExercise(self::createExercise($day->getWeek()->getProgram()->getAuthor(), 'Prescription save test'));
        $this->entityManager()->flush();

        $exercise->getPrescription()->setSets(5)->setRestSeconds(120);
        $this->editor()->savePrescription($exercise);
        $id = $exercise->getId();
        $this->entityManager()->clear();

        $stored = $this->entityManager()->find(ProgramExercise::class, $id);
        self::assertInstanceOf(ProgramExercise::class, $stored);
        self::assertSame(5, $stored->getPrescription()->getSets());
        self::assertSame(120, $stored->getPrescription()->getRestSeconds());
    }

    /**
     * A stored day of a new program the coach writes for themself.
     */
    private function day(): ProgramDay
    {
        $coach = self::createUser(self::COACH, [User::ROLE_COACH]);
        $program = new Program($coach, $coach, 'Program editor test', new \DateTimeImmutable('today'));
        $day = $program->addWeek()->addDay('Day 1');
        $this->entityManager()->persist($program);
        $this->entityManager()->flush();

        return $day;
    }

    private function editor(): ProgramEditor
    {
        return self::getContainer()->get(ProgramEditor::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
