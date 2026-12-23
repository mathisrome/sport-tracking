<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;
use App\Repository\CoachAthleteRepository;
use App\Repository\UserRepository;
use App\Service\AccountEraser;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Account deletion (GDPR, #34): what goes with the account and what its athletes keep.
 */
final class AccountEraserTest extends KernelTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesUsers;

    private EntityManagerInterface $em;
    private User $coach;
    private User $athlete;
    private Exercise $press;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->coach = self::createUser('coach@account-eraser.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@account-eraser.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $this->athlete);
        $this->press = self::createExercise($this->coach, 'Eraser Press', Muscle::Chest, 'Développé maison');
    }

    public function testDeletingACoachKeepsTheProgramsTheyWroteWithTheirPrivateExercises(): void
    {
        $program = $this->program($this->athlete);
        $session = WorkoutSession::start($program->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day.'), 1, new \DateTimeImmutable('-1 day'));
        $this->em->persist($session);
        $ownProgram = $this->program($this->coach);
        $this->em->flush();
        [$programId, $sessionId, $ownProgramId, $coachId, $athleteId] = [$program->getId(), $session->getId(), $ownProgram->getId(), $this->coach->getId(), $this->athlete->getId()];

        self::getContainer()->get(AccountEraser::class)->erase($this->coach);
        $this->em->clear();

        self::assertNull($this->em->find(User::class, $coachId));
        self::assertNull($this->em->find(Program::class, $ownProgramId), 'The coach\'s own program goes with them.');
        self::assertNull(self::getContainer()->get(CoachAthleteRepository::class)->findOneBy(['athlete' => $athleteId]), 'The link goes with them.');

        $kept = $this->em->find(Program::class, $programId);
        self::assertInstanceOf(Program::class, $kept);
        self::assertNull($kept->getAuthor());
        $prescribed = $kept->getWeek(1)?->getOrderedDays()[0]->getOrderedExercises()[0]->getExercise();
        self::assertInstanceOf(Exercise::class, $prescribed);
        self::assertSame($athleteId, $prescribed->getOwner()?->getId(), 'The athlete owns a copy of the exercise.');
        self::assertSame('Eraser Press', $prescribed->getNameEn());
        self::assertSame('Développé maison', $prescribed->getNameFr());

        $played = $this->em->find(WorkoutSession::class, $sessionId);
        self::assertInstanceOf(WorkoutSession::class, $played, 'The history stays.');
        self::assertSame($prescribed->getId(), $played->getExercises()[0]->getExercise()->getId());
    }

    public function testDeletingAnAthleteDeletesTheirProgramsAndSessions(): void
    {
        $program = $this->program($this->athlete);
        $session = WorkoutSession::start($program->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day.'), 1, new \DateTimeImmutable('-1 day'));
        $this->em->persist($session);
        $checkIn = new WellnessCheckIn($session)->rate(WellnessCriterion::Mood, WellnessRating::Good);
        $this->em->persist($checkIn);
        $this->em->flush();
        [$programId, $sessionId, $checkInId, $pressId] = [$program->getId(), $session->getId(), $checkIn->getId(), $this->press->getId()];

        self::getContainer()->get(AccountEraser::class)->erase($this->athlete);
        $this->em->clear();

        self::assertNull($this->em->find(Program::class, $programId));
        self::assertNull($this->em->find(WorkoutSession::class, $sessionId));
        self::assertNull($this->em->find(WellnessCheckIn::class, $checkInId), 'Health data goes with the account.');
        self::assertNotNull($this->em->find(Exercise::class, $pressId), 'The coach keeps their exercise.');
    }

    public function testAnAthleteWhoAlreadyHasTheExerciseUnderItsNameKeepsTheirsInsteadOfACopy(): void
    {
        $own = self::createExercise($this->athlete, 'Eraser Press', Muscle::Chest);
        $program = $this->program($this->athlete);
        [$programId, $ownId, $athleteId] = [$program->getId(), $own->getId(), $this->athlete->getId()];

        self::getContainer()->get(AccountEraser::class)->erase($this->coach);
        $this->em->clear();

        $kept = $this->em->find(Program::class, $programId);
        self::assertInstanceOf(Program::class, $kept);
        self::assertSame($ownId, $kept->getWeek(1)?->getOrderedDays()[0]->getOrderedExercises()[0]->getExercise()->getId());
        self::assertCount(1, $this->em->getRepository(Exercise::class)->findBy(['owner' => $athleteId]), 'No second exercise under the same name.');
    }

    public function testTheLastAdminCannotBeErased(): void
    {
        $admin = self::createUser('admin@account-eraser.test', [User::ROLE_ADMIN]);
        $adminId = $admin->getId();
        // The shared test DB holds other admins: the repository says there are none left.
        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('countActiveAdminsOtherThan')->willReturn(0);
        self::getContainer()->set(UserRepository::class, $userRepository);

        try {
            self::getContainer()->get(AccountEraser::class)->erase($admin);
            self::fail('The last admin was erased.');
        } catch (\LogicException) {
        }

        $this->em->clear();
        self::assertNotNull($this->em->find(User::class, $adminId));
    }

    private function program(User $athlete): Program
    {
        $program = new Program($athlete, $this->coach, 'Eraser program', new \DateTimeImmutable('-7 days'));
        $program->addWeek()->publish()->addDay('Upper')->addExercise($this->press)->getPrescription()->setSets(3)->setReps(8);
        $this->em->persist($program);
        $this->em->flush();

        return $program;
    }
}
