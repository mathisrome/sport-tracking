<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Security\Voter\CoachAthleteVoter;
use App\Tests\Support\AuthenticatesAs;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * A coach ends only their own links that are still open (C6), through the real authorization checker.
 */
final class CoachAthleteVoterTest extends KernelTestCase
{
    use AuthenticatesAs;
    use CreatesCoachAthleteLinks;
    use CreatesUsers;

    private User $coach;
    private User $athlete;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->coach = self::createUser('coach@coach-athlete-voter.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@coach-athlete-voter.test', [User::ROLE_ATHLETE]);
    }

    public function testCoachEndsTheirActiveLinkAndPendingInvitation(): void
    {
        self::authenticateAs($this->coach);

        self::assertTrue($this->canEnd(self::activeLink($this->coach, $this->athlete)));
        self::assertTrue($this->canEnd(new CoachAthlete($this->coach, 'pending@coach-athlete-voter.test')));
    }

    public function testAnEndedLinkCannotBeEndedAgain(): void
    {
        self::authenticateAs($this->coach);

        self::assertFalse($this->canEnd(self::activeLink($this->coach, $this->athlete)->end()));
    }

    public function testOtherUsersCannotEndTheLink(): void
    {
        $link = self::activeLink($this->coach, $this->athlete);

        self::authenticateAs(self::createUser('other@coach-athlete-voter.test', [User::ROLE_COACH]));
        self::assertFalse($this->canEnd($link), 'Another coach.');

        self::authenticateAs($this->athlete);
        self::assertFalse($this->canEnd($link), 'The athlete is not a coach.');
    }

    public function testOnlyTheCoachOfAnActiveLinkDecidesOnTheRpe(): void
    {
        $link = self::activeLink($this->coach, $this->athlete);

        self::authenticateAs($this->coach);
        self::assertTrue($this->canRequireRpe($link));
        self::assertFalse($this->canRequireRpe(new CoachAthlete($this->coach, 'pending@coach-athlete-voter.test')), 'Not accepted yet.');
        self::assertFalse($this->canRequireRpe(self::activeLink($this->coach, $this->athlete)->end()), 'A former athlete.');

        self::authenticateAs(self::createUser('other@coach-athlete-voter.test', [User::ROLE_COACH]));
        self::assertFalse($this->canRequireRpe($link), 'Another coach.');

        self::authenticateAs($this->athlete);
        self::assertFalse($this->canRequireRpe($link), 'The athlete.');
    }

    private function canRequireRpe(CoachAthlete $link): bool
    {
        return self::getContainer()->get(AuthorizationCheckerInterface::class)->isGranted(CoachAthleteVoter::REQUIRE_RPE, $link);
    }

    private function canEnd(CoachAthlete $link): bool
    {
        return self::getContainer()->get(AuthorizationCheckerInterface::class)->isGranted(CoachAthleteVoter::END, $link);
    }
}
