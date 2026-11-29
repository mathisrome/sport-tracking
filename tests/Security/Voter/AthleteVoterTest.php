<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Security\Voter\AthleteVoter;
use App\Tests\Support\AuthenticatesAs;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * A coach only sees their active athletes (§3), through the real authorization checker.
 */
final class AthleteVoterTest extends KernelTestCase
{
    use AuthenticatesAs;
    use CreatesCoachAthleteLinks;
    use CreatesUsers;

    private User $coach;
    private User $athlete;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->coach = self::createUser('coach@athlete-voter.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@athlete-voter.test', [User::ROLE_ATHLETE]);
    }

    public function testCoachSeesTheirActiveAthlete(): void
    {
        self::createActiveLink($this->coach, $this->athlete);

        self::assertTrue($this->isGranted($this->coach, $this->athlete));
    }

    public function testCoachDoesNotSeeAnotherCoachsAthlete(): void
    {
        $otherCoach = self::createUser('other-coach@athlete-voter.test', [User::ROLE_COACH]);
        self::createActiveLink($otherCoach, $this->athlete);

        self::assertFalse($this->isGranted($this->coach, $this->athlete));
    }

    public function testPendingInvitationGrantsNothing(): void
    {
        self::persistLink(new CoachAthlete($this->coach, (string) $this->athlete->getEmail()));

        self::assertFalse($this->isGranted($this->coach, $this->athlete));
    }

    public function testEndedLinkGrantsNothing(): void
    {
        self::persistLink(self::activeLink($this->coach, $this->athlete)->end());

        self::assertFalse($this->isGranted($this->coach, $this->athlete));
    }

    public function testAthleteDoesNotGetCoachAccessToTheirCoach(): void
    {
        self::createActiveLink($this->coach, $this->athlete);

        self::assertFalse($this->isGranted($this->athlete, $this->coach));
    }

    public function testFormerCoachLosesAccessOnceTheyAreNoLongerACoach(): void
    {
        self::createActiveLink($this->coach, $this->athlete);
        $this->coach->setRoles([User::ROLE_ATHLETE]);

        self::assertFalse($this->isGranted($this->coach, $this->athlete));
    }

    public function testCoachOfACoachSeesThem(): void
    {
        $headCoach = self::createUser('head-coach@athlete-voter.test', [User::ROLE_COACH]);
        self::createActiveLink($headCoach, $this->coach);

        self::assertTrue($this->isGranted($headCoach, $this->coach));
        self::assertFalse($this->isGranted($headCoach, $this->athlete));
    }

    public function testVoterAbstainsOnOtherAttributesAndSubjects(): void
    {
        $voter = self::getContainer()->get(AthleteVoter::class);
        $token = new UsernamePasswordToken($this->coach, 'main', $this->coach->getRoles());

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $this->athlete, ['PROGRAM_EDIT']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, new \stdClass(), [AthleteVoter::VIEW]));
    }

    private function isGranted(User $viewer, User $athlete): bool
    {
        self::authenticateAs($viewer);

        return self::getContainer()->get(AuthorizationCheckerInterface::class)->isGranted(AthleteVoter::VIEW, $athlete);
    }
}
