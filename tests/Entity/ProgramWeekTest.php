<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\Muscle;
use App\Enum\ProgramStatus;
use App\Repository\ProgramRepository;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * C3 · Organising the days of a week (add up to 7, reorder, duplicate, remove) and duplicating a
 * whole program (§5.3).
 */
final class ProgramWeekTest extends KernelTestCase
{
    use CreatesUsers;

    public function testDaysAreAddedUpToSeven(): void
    {
        $week = $this->week();
        for ($i = 1; $i <= ProgramWeek::MAX_DAYS; ++$i) {
            self::assertFalse($week->isFull());
            self::assertSame($i, $week->addDay('Day '.$i)->getPosition());
        }

        self::assertTrue($week->isFull());
        $this->expectException(\LogicException::class);
        $week->addDay('Day 8');
    }

    public function testADayMovesOnePlaceAndNotPastTheEnds(): void
    {
        $week = $this->week();
        $upper = $week->addDay('Upper');
        $lower = $week->addDay('Lower');
        $full = $week->addDay('Full');

        $week->moveDay($full, -1);
        self::assertSame(['Upper', 'Full', 'Lower'], $this->names($week));

        $week->moveDay($upper, -1);
        $week->moveDay($lower, 1);
        self::assertSame(['Upper', 'Full', 'Lower'], $this->names($week), 'Nothing moves past either end.');

        $week->moveDay($upper, 1);
        self::assertSame(['Full', 'Upper', 'Lower'], $this->names($week));
        self::assertSame([1, 2, 3], array_map(static fn (ProgramDay $day): int => $day->getPosition(), $week->getOrderedDays()));
    }

    public function testADuplicatedDayIsInsertedRightAfterItsSourceWithItsExercises(): void
    {
        $week = $this->week();
        $upper = $week->addDay('Upper')->setSuggestedWeekday(1);
        $week->addDay('Lower');
        $press = $upper->addExercise(new Exercise(null, Muscle::Chest)->setNameEn('Chest Press'));
        $press->getPrescription()->setSets(3)->setReps(8, 10)->setRestSeconds(90);

        $copy = $week->duplicateDay($upper);

        self::assertSame(['Upper', 'Upper', 'Lower'], $this->names($week));
        self::assertSame(2, $copy->getPosition());
        self::assertNotSame($upper, $copy);
        self::assertSame(1, $copy->getSuggestedWeekday());
        self::assertCount(1, $copy->getExercises());
        $copiedPress = $copy->getExercises()->first();
        self::assertNotFalse($copiedPress);
        self::assertSame($press->getExercise(), $copiedPress->getExercise());
        self::assertNotSame($press->getPrescription(), $copiedPress->getPrescription(), 'A deep copy: editing it leaves the source alone.');
        self::assertSame(10, $copiedPress->getPrescription()->getRepsMax());
        self::assertSame(90, $copiedPress->getPrescription()->getRestSeconds());
    }

    public function testRemovingADayClosesTheGap(): void
    {
        $week = $this->week();
        $upper = $week->addDay('Upper');
        $week->addDay('Lower');
        $week->addDay('Full');

        $week->removeDay($upper);

        self::assertSame(['Lower', 'Full'], $this->names($week));
        self::assertSame([1, 2], array_map(static fn (ProgramDay $day): int => $day->getPosition(), $week->getOrderedDays()));
        self::assertSame(3, $week->addDay('Arms')->getPosition());
    }

    public function testADuplicatedProgramIsADraftCopyByItsNewAuthor(): void
    {
        $athlete = new User()->setEmail('athlete@program-week.test');
        $coach = new User()->setEmail('coach@program-week.test');
        $program = new Program($athlete, $athlete, 'Hypertrophy', new \DateTimeImmutable('2026-12-07'))
            ->setGoal('Bigger arms')
            ->setPlannedWeeks(6);
        $program->addWeek()->addDay('Upper');
        $week2 = $program->addWeek()->publish();
        $week2->addDay('Upper');
        $week2->addDay('Lower');
        $program->archive();

        $copy = $program->duplicate($coach, 'Hypertrophy (copy)');

        self::assertSame('Hypertrophy (copy)', $copy->getName());
        self::assertSame($athlete, $copy->getAthlete());
        self::assertSame($coach, $copy->getAuthor());
        self::assertSame(ProgramStatus::Draft, $copy->getStatus());
        self::assertSame('Bigger arms', $copy->getGoal());
        self::assertSame(6, $copy->getPlannedWeeks());
        self::assertEquals(new \DateTimeImmutable('2026-12-07'), $copy->getStartDate());
        self::assertSame([1, 2], $copy->getWeeks()->map(static fn (ProgramWeek $week): int => $week->getNumber())->getValues());
        self::assertFalse($copy->getWeeks()->exists(static fn (int $i, ProgramWeek $week): bool => $week->isPublished()), 'Every week of the copy is a draft.');
        $copiedWeek2 = $copy->getWeeks()->get(1);
        self::assertInstanceOf(ProgramWeek::class, $copiedWeek2);
        self::assertSame(['Upper', 'Lower'], $this->names($copiedWeek2));
    }

    /**
     * Swapping two days changes both positions in one flush: MariaDB checks a unique index row by row,
     * so the position only has a plain index.
     */
    public function testReorderedAndDuplicatedDaysArePersisted(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $athlete = self::createUser('athlete@program-week.test', [User::ROLE_ATHLETE]);
        $program = new Program($athlete, $athlete, 'Split', new \DateTimeImmutable('today'));
        $week = $program->addWeek();
        $upper = $week->addDay('Upper');
        $week->addDay('Lower');
        $em->persist($program);
        $em->flush();

        $week->moveDay($upper, 1);
        $em->flush();
        $week->duplicateDay($upper);
        $em->flush();
        $em->clear();

        $reloaded = self::getContainer()->get(ProgramRepository::class)->find($program->getId());
        self::assertNotNull($reloaded);
        $reloadedWeek = $reloaded->getWeeks()->first();
        self::assertInstanceOf(ProgramWeek::class, $reloadedWeek);
        self::assertSame(['Lower', 'Upper', 'Upper'], $this->names($reloadedWeek));
    }

    private function week(): ProgramWeek
    {
        $athlete = new User()->setEmail('athlete@program-week.test');

        return new Program($athlete, $athlete, 'Split', new \DateTimeImmutable('today'))->addWeek();
    }

    /**
     * @return list<string>
     */
    private function names(ProgramWeek $week): array
    {
        return array_map(static fn (ProgramDay $day): string => $day->getName(), $week->getOrderedDays());
    }
}
