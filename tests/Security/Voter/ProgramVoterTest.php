<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Program;
use App\Entity\User;
use App\Security\Voter\ProgramVoter;
use App\Tests\Support\AuthenticatesAs;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Program rights (§3) through the real authorization checker: a coach, an athlete on their own
 * (quota of one program), a coached athlete, and another coach.
 */
final class ProgramVoterTest extends KernelTestCase
{
    use AuthenticatesAs;
    use CreatesCoachAthleteLinks;
    use CreatesUsers;

    private User $coach;
    private User $athlete;
    private User $autonomous;
    private User $otherCoach;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->coach = self::createUser('coach@program-voter.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@program-voter.test', [User::ROLE_ATHLETE]);
        $this->autonomous = self::createUser('autonomous@program-voter.test', [User::ROLE_ATHLETE]);
        $this->otherCoach = self::createUser('other-coach@program-voter.test', [User::ROLE_COACH]);
        self::createActiveLink($this->coach, $this->athlete);
    }

    public function testCoachCreatesForThemselfAndTheirAthletesWithoutLimit(): void
    {
        $this->program($this->coach, $this->coach);
        $this->program($this->coach, $this->coach);
        $this->program($this->athlete, $this->coach);

        self::assertTrue($this->isGranted($this->coach, ProgramVoter::CREATE));
        self::assertTrue($this->isGranted($this->coach, ProgramVoter::CREATE, $this->coach));
        self::assertTrue($this->isGranted($this->coach, ProgramVoter::CREATE, $this->athlete));
        self::assertFalse($this->isGranted($this->coach, ProgramVoter::CREATE, $this->autonomous), 'Not their athlete.');
        self::assertFalse($this->isGranted($this->otherCoach, ProgramVoter::CREATE, $this->athlete));
    }

    public function testAnAthleteWritesOneProgramForThemselfEvenOnceArchived(): void
    {
        self::assertTrue($this->isGranted($this->autonomous, ProgramVoter::CREATE));
        self::assertTrue($this->isGranted($this->autonomous, ProgramVoter::CREATE, $this->autonomous));
        self::assertFalse($this->isGranted($this->autonomous, ProgramVoter::CREATE, $this->athlete), 'For themself only.');

        $this->program($this->autonomous, $this->autonomous)->archive();
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertFalse($this->isGranted($this->autonomous, ProgramVoter::CREATE));
        self::assertFalse($this->isGranted($this->autonomous, ProgramVoter::CREATE, $this->autonomous));
    }

    public function testProgramsWrittenByTheCoachDoNotCountInTheAthletesQuota(): void
    {
        $this->program($this->athlete, $this->coach);
        $this->program($this->athlete, $this->coach);

        self::assertTrue($this->isGranted($this->athlete, ProgramVoter::CREATE, $this->athlete));
    }

    public function testOnlyTheAuthorEditsAndArchives(): void
    {
        $byCoach = $this->program($this->athlete, $this->coach);
        $byAthlete = $this->program($this->athlete, $this->athlete);

        foreach ([ProgramVoter::EDIT, ProgramVoter::ARCHIVE, ProgramVoter::PUBLISH] as $attribute) {
            self::assertTrue($this->isGranted($this->coach, $attribute, $byCoach), $attribute);
            self::assertFalse($this->isGranted($this->athlete, $attribute, $byCoach), $attribute.': the athlete follows it, the coach wrote it.');
            self::assertFalse($this->isGranted($this->otherCoach, $attribute, $byCoach), $attribute);
            self::assertTrue($this->isGranted($this->athlete, $attribute, $byAthlete), $attribute);
            self::assertFalse($this->isGranted($this->coach, $attribute, $byAthlete), $attribute.': written by the athlete.');
        }
    }

    public function testTheAthleteArchivesAProgramWhoseAuthorDeletedTheirAccount(): void
    {
        $orphan = $this->program($this->athlete, $this->coach);
        // AccountEraser leaves the program with no author (ON DELETE SET NULL).
        new \ReflectionProperty(Program::class, 'author')->setValue($orphan, null);

        self::assertTrue($this->isGranted($this->athlete, ProgramVoter::ARCHIVE, $orphan));
        self::assertFalse($this->isGranted($this->athlete, ProgramVoter::EDIT, $orphan), 'Archiving only.');
        self::assertFalse($this->isGranted($this->autonomous, ProgramVoter::ARCHIVE, $orphan), 'Not their program.');
        self::assertFalse($this->isGranted($this->athlete, ProgramVoter::ARCHIVE, $orphan->archive()), 'Already archived.');
    }

    public function testTheAthleteSeesTheirProgramsAndTheirCoachOnlyTheOnesTheyWrote(): void
    {
        $byAthlete = $this->program($this->athlete, $this->athlete);
        $byCoach = $this->program($this->athlete, $this->coach);

        self::assertTrue($this->isGranted($this->athlete, ProgramVoter::VIEW, $byAthlete));
        self::assertTrue($this->isGranted($this->athlete, ProgramVoter::VIEW, $byCoach));
        self::assertTrue($this->isGranted($this->coach, ProgramVoter::VIEW, $byCoach));
        self::assertFalse($this->isGranted($this->coach, ProgramVoter::VIEW, $byAthlete), 'Written by the athlete.');
        self::assertFalse($this->isGranted($this->otherCoach, ProgramVoter::VIEW, $byAthlete));
        self::assertFalse($this->isGranted($this->autonomous, ProgramVoter::VIEW, $byAthlete));
    }

    public function testAnArchivedProgramIsNoLongerEditedButMayBeDuplicated(): void
    {
        $program = $this->program($this->athlete, $this->coach)->archive();

        self::assertFalse($this->isGranted($this->coach, ProgramVoter::EDIT, $program));
        self::assertFalse($this->isGranted($this->coach, ProgramVoter::ARCHIVE, $program));
        self::assertFalse($this->isGranted($this->coach, ProgramVoter::PUBLISH, $program));
        self::assertTrue($this->isGranted($this->coach, ProgramVoter::DUPLICATE, $program));
    }

    public function testOnlyADraftIsPublished(): void
    {
        $program = $this->program($this->athlete, $this->coach);
        self::assertTrue($this->isGranted($this->coach, ProgramVoter::PUBLISH, $program));

        $program->activate();
        self::assertFalse($this->isGranted($this->coach, ProgramVoter::PUBLISH, $program), 'Already published.');
        self::assertTrue($this->isGranted($this->coach, ProgramVoter::EDIT, $program), 'Its weeks are still prepared.');
    }

    public function testTheAthletesOwnProgramCannotBeDuplicatedPastTheQuota(): void
    {
        $program = $this->program($this->autonomous, $this->autonomous);

        self::assertTrue($this->isGranted($this->autonomous, ProgramVoter::EDIT, $program));
        self::assertFalse($this->isGranted($this->autonomous, ProgramVoter::DUPLICATE, $program));
    }

    public function testAFormerCoachNoLongerEditsTheirAthletesProgram(): void
    {
        $program = $this->program($this->athlete, $this->coach);
        $link = self::links()->findActiveForAthlete($this->athlete);
        self::assertNotNull($link);
        $link->end();
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertFalse($this->isGranted($this->coach, ProgramVoter::EDIT, $program));
        self::assertFalse($this->isGranted($this->coach, ProgramVoter::DUPLICATE, $program));
        self::assertFalse($this->isGranted($this->coach, ProgramVoter::VIEW, $program));
    }

    public function testAnAdminWritesProgramsAsACoachAndSeesNoOneElses(): void
    {
        $admin = self::createUser('admin@program-voter.test', [User::ROLE_ADMIN]);
        $program = $this->program($this->athlete, $this->coach);

        self::assertTrue($this->isGranted($admin, ProgramVoter::CREATE, $admin));
        self::assertFalse($this->isGranted($admin, ProgramVoter::CREATE, $this->athlete), 'Not one of their athletes.');
        self::assertFalse($this->isGranted($admin, ProgramVoter::VIEW, $program), "Another coach's athlete.");
        self::assertFalse($this->isGranted($admin, ProgramVoter::EDIT, $program));

        $ownAthlete = self::createUser('admins-athlete@program-voter.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($admin, $ownAthlete);
        self::assertTrue($this->isGranted($admin, ProgramVoter::CREATE, $ownAthlete));
    }

    public function testVoterAbstainsOnOtherAttributesAndSubjects(): void
    {
        $voter = self::getContainer()->get(ProgramVoter::class);
        $token = new UsernamePasswordToken($this->coach, 'main', $this->coach->getRoles());

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $this->program($this->coach, $this->coach), ['EXERCISE_EDIT']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, new \stdClass(), [ProgramVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $this->coach, [ProgramVoter::EDIT]));
    }

    private function program(User $athlete, User $author): Program
    {
        $program = new Program($athlete, $author, 'Program', new \DateTimeImmutable('today'));
        $program->addWeek();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        return $program;
    }

    private function isGranted(User $viewer, string $attribute, mixed $subject = null): bool
    {
        self::authenticateAs($viewer);

        return self::getContainer()->get(AuthorizationCheckerInterface::class)->isGranted($attribute, $subject);
    }
}
