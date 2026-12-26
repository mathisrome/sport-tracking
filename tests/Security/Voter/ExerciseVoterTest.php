<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Exercise;
use App\Entity\User;
use App\Security\Voter\ExerciseVoter;
use App\Tests\Support\AuthenticatesAs;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ExerciseUsageStub;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Exercise library rights (§3), through the real authorization checker.
 */
final class ExerciseVoterTest extends KernelTestCase
{
    use AuthenticatesAs;
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesUsers;

    private User $admin;
    private User $coach;
    private User $otherCoach;
    private User $athlete;
    private Exercise $global;
    private Exercise $coachPrivate;

    protected function setUp(): void
    {
        self::bootKernel();
        self::purgeTestExercises();
        $this->admin = self::createUser('admin@exercise-voter.test', [User::ROLE_ADMIN]);
        $this->coach = self::createUser('coach@exercise-voter.test', [User::ROLE_COACH]);
        $this->otherCoach = self::createUser('other-coach@exercise-voter.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@exercise-voter.test', [User::ROLE_ATHLETE]);
        $this->global = self::createExercise(null, self::GLOBAL_PREFIX.'Bench Press');
        $this->coachPrivate = self::createExercise($this->coach, 'Coach Press');
    }

    public function testAdminManagesGlobalExercisesAndTheirOwnOnly(): void
    {
        self::authenticateAs($this->admin);

        self::assertTrue($this->can(ExerciseVoter::CREATE));
        self::assertTrue($this->can(ExerciseVoter::VIEW, $this->global));
        self::assertTrue($this->can(ExerciseVoter::EDIT, $this->global));
        self::assertTrue($this->can(ExerciseVoter::DELETE, $this->global));
        self::assertFalse($this->can(ExerciseVoter::VIEW, $this->coachPrivate));
        self::assertFalse($this->can(ExerciseVoter::EDIT, $this->coachPrivate));

        $own = self::createExercise($this->admin, 'Admin Press');
        self::assertTrue($this->can(ExerciseVoter::EDIT, $own));
        self::assertTrue($this->can(ExerciseVoter::DELETE, $own));
    }

    public function testCoachReadsGlobalExercisesAndManagesTheirOwn(): void
    {
        self::authenticateAs($this->coach);

        self::assertTrue($this->can(ExerciseVoter::CREATE));
        self::assertTrue($this->can(ExerciseVoter::VIEW, $this->global));
        self::assertFalse($this->can(ExerciseVoter::EDIT, $this->global));
        self::assertFalse($this->can(ExerciseVoter::DELETE, $this->global));
        self::assertTrue($this->can(ExerciseVoter::VIEW, $this->coachPrivate));
        self::assertTrue($this->can(ExerciseVoter::EDIT, $this->coachPrivate));
        self::assertTrue($this->can(ExerciseVoter::DELETE, $this->coachPrivate));
    }

    public function testACoachDoesNotSeeAnotherCoachsPrivateExercises(): void
    {
        self::authenticateAs($this->otherCoach);

        self::assertFalse($this->can(ExerciseVoter::VIEW, $this->coachPrivate));
        self::assertFalse($this->can(ExerciseVoter::EDIT, $this->coachPrivate));
        self::assertFalse($this->can(ExerciseVoter::DELETE, $this->coachPrivate));
    }

    public function testAnAthleteWithoutCoachOnlyReadsTheGlobalLibrary(): void
    {
        self::authenticateAs($this->athlete);

        self::assertFalse($this->can(ExerciseVoter::CREATE), 'Athletes\' private exercises come in V2.');
        self::assertTrue($this->can(ExerciseVoter::VIEW, $this->global));
        self::assertFalse($this->can(ExerciseVoter::EDIT, $this->global));
        self::assertFalse($this->can(ExerciseVoter::DELETE, $this->global));
        self::assertFalse($this->can(ExerciseVoter::VIEW, $this->coachPrivate));
    }

    public function testACoachedAthleteOnlyReadsTheGlobalLibrary(): void
    {
        self::createActiveLink($this->coach, $this->athlete);
        self::authenticateAs($this->athlete);

        self::assertFalse($this->can(ExerciseVoter::CREATE));
        self::assertTrue($this->can(ExerciseVoter::VIEW, $this->global));
        self::assertFalse($this->can(ExerciseVoter::EDIT, $this->global));
        self::assertFalse($this->can(ExerciseVoter::VIEW, $this->coachPrivate), 'Not even their coach\'s private exercises.');
        self::assertFalse($this->can(ExerciseVoter::EDIT, $this->coachPrivate));
    }

    public function testAUsedExerciseCannotBeDeleted(): void
    {
        ExerciseUsageStub::install(self::getContainer(), $this->coachPrivate, $this->global);

        self::authenticateAs($this->coach);
        self::assertTrue($this->can(ExerciseVoter::EDIT, $this->coachPrivate), 'A used exercise stays editable.');
        self::assertFalse($this->can(ExerciseVoter::DELETE, $this->coachPrivate));

        self::authenticateAs($this->admin);
        self::assertFalse($this->can(ExerciseVoter::DELETE, $this->global));
    }

    private function can(string $attribute, ?Exercise $exercise = null): bool
    {
        return self::getContainer()->get(AuthorizationCheckerInterface::class)->isGranted($attribute, $exercise);
    }
}
