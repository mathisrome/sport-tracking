<?php

declare(strict_types=1);

namespace App\Tests\Coaching;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\CoachAthleteStatus;
use App\Repository\CoachAthleteRepository;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use App\Validator\OneActiveCoachPerAthlete;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Coach ↔ athlete link rules (§3): 0 or 1 active coach per athlete, a coach may be coached
 * by another coach, nobody is their own coach.
 */
final class CoachAthleteTest extends KernelTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesUsers;

    private User $coach;
    private User $otherCoach;
    private User $athlete;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->coach = self::createUser('coach@coach-athlete.test', [User::ROLE_COACH]);
        $this->otherCoach = self::createUser('other-coach@coach-athlete.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@coach-athlete.test', [User::ROLE_ATHLETE]);
    }

    public function testInvitationIsPendingUntilAccepted(): void
    {
        $invitedAt = new \DateTimeImmutable('2026-11-01 10:00');
        $link = new CoachAthlete($this->coach, (string) $this->athlete->getEmail(), $invitedAt);

        self::assertSame(CoachAthleteStatus::Pending, $link->getStatus());
        self::assertNull($link->getAthlete());
        self::assertSame(64, \strlen($link->getToken()));
        self::assertSame($invitedAt, $link->getInvitedAt());

        $acceptedAt = new \DateTimeImmutable('2026-11-02 08:00');
        $link->accept($this->athlete, $acceptedAt);

        self::assertSame(CoachAthleteStatus::Active, $link->getStatus());
        self::assertSame($this->athlete, $link->getAthlete());
        self::assertSame($acceptedAt, $link->getAcceptedAt());
        self::assertCount(0, $this->validate($link));
    }

    public function testOnlyAPendingInvitationCanBeAccepted(): void
    {
        $link = self::createActiveLink($this->coach, $this->athlete);

        $this->expectException(\LogicException::class);
        $link->accept($this->athlete);
    }

    public function testAnAthleteCannotHaveTwoActiveCoaches(): void
    {
        self::createActiveLink($this->coach, $this->athlete);

        $violations = $this->validate(self::activeLink($this->otherCoach, $this->athlete));

        self::assertCount(1, $violations);
        self::assertSame('athlete', $violations[0]->getPropertyPath());
        self::assertSame(OneActiveCoachPerAthlete::ALREADY_COACHED_ERROR, $violations[0]->getCode());
        self::assertSame('Ce sportif est déjà suivi par un coach.', $violations[0]->getMessage());
    }

    public function testTheDatabaseRejectsASecondActiveCoach(): void
    {
        self::createActiveLink($this->coach, $this->athlete);

        $this->expectException(UniqueConstraintViolationException::class);
        self::createActiveLink($this->otherCoach, $this->athlete);
    }

    public function testAnAthleteCanTakeANewCoachOnceThePreviousLinkHasEnded(): void
    {
        $first = self::createActiveLink($this->coach, $this->athlete);
        $first->end();
        // The UPDATE must reach the database before the new active link is inserted.
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $second = self::createActiveLink($this->otherCoach, $this->athlete);

        self::assertSame(CoachAthleteStatus::Ended, $first->getStatus());
        self::assertNotNull($first->getEndedAt());
        self::assertSame($second, self::getContainer()->get(CoachAthleteRepository::class)->findActiveForAthlete($this->athlete));
    }

    public function testPendingInvitationsDoNotCountAsACoach(): void
    {
        self::createActiveLink($this->coach, $this->athlete);

        $pending = new CoachAthlete($this->otherCoach, (string) $this->athlete->getEmail());

        self::assertCount(0, $this->validate($pending));
    }

    public function testACoachCanBeCoachedByAnotherCoach(): void
    {
        self::assertCount(0, $this->validate(self::activeLink($this->otherCoach, $this->coach)));
    }

    public function testNobodyIsTheirOwnCoach(): void
    {
        $violations = $this->validate(self::activeLink($this->coach, $this->coach));

        self::assertCount(1, $violations);
        self::assertSame('Vous ne pouvez pas être votre propre coach.', $violations[0]->getMessage());
    }

    public function testTheDatabaseRejectsSelfCoaching(): void
    {
        try {
            self::createActiveLink($this->coach, $this->coach);
            self::fail('The CHECK constraint should reject a self-coaching link.');
        } catch (DriverException $e) {
            self::assertStringContainsStringIgnoringCase(CoachAthlete::CHECK_NOT_SELF, $e->getMessage());
        }
    }

    private function validate(CoachAthlete $link): ConstraintViolationListInterface
    {
        return self::getContainer()->get(ValidatorInterface::class)->validate($link);
    }
}
