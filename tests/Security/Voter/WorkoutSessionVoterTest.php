<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\CoachAthlete;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Security\Voter\WorkoutSessionVoter;
use App\Tests\Support\AuthenticatesAs;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Workout session rights (§3) through the real authorization checker: the athlete plays and sees their
 * sessions, their coach sees them, another coach sees nothing.
 */
final class WorkoutSessionVoterTest extends KernelTestCase
{
    use AuthenticatesAs;
    use ClockSensitiveTrait;
    use CreatesCoachAthleteLinks;
    use CreatesUsers;

    private User $coach;
    private User $athlete;
    private User $otherCoach;
    private User $otherAthlete;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->coach = self::createUser('coach@workout-session-voter.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@workout-session-voter.test', [User::ROLE_ATHLETE]);
        $this->otherCoach = self::createUser('other-coach@workout-session-voter.test', [User::ROLE_COACH]);
        $this->otherAthlete = self::createUser('other-athlete@workout-session-voter.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $this->athlete);
    }

    public function testOnlyTheAthleteStartsAPublishedDayOfTheirActiveProgram(): void
    {
        $day = $this->day($this->athlete, $this->coach);

        self::assertTrue($this->isGranted($this->athlete, WorkoutSessionVoter::START, $day));
        self::assertFalse($this->isGranted($this->coach, WorkoutSessionVoter::START, $day), 'The coach trains on their own programs only.');
        self::assertFalse($this->isGranted($this->otherAthlete, WorkoutSessionVoter::START, $day));
    }

    public function testADraftProgramOrAnUnpublishedWeekCannotBeStarted(): void
    {
        $draft = $this->day($this->athlete, $this->coach, active: false);
        self::assertFalse($this->isGranted($this->athlete, WorkoutSessionVoter::START, $draft));

        $unpublished = $this->day($this->athlete, $this->coach, published: false);
        self::assertFalse($this->isGranted($this->athlete, WorkoutSessionVoter::START, $unpublished));
    }

    public function testTheAthleteAndTheirCoachSeeTheSessionAnotherCoachDoesNot(): void
    {
        $session = $this->session($this->day($this->athlete, $this->coach));

        self::assertTrue($this->isGranted($this->athlete, WorkoutSessionVoter::VIEW, $session));
        self::assertTrue($this->isGranted($this->coach, WorkoutSessionVoter::VIEW, $session));
        self::assertFalse($this->isGranted($this->otherCoach, WorkoutSessionVoter::VIEW, $session));
        self::assertFalse($this->isGranted($this->otherAthlete, WorkoutSessionVoter::VIEW, $session));
    }

    public function testOnlyTheAthleteLogsWhileTheSessionIsInProgress(): void
    {
        $session = $this->session($this->day($this->athlete, $this->coach));

        self::assertTrue($this->isGranted($this->athlete, WorkoutSessionVoter::PLAY, $session));
        self::assertFalse($this->isGranted($this->coach, WorkoutSessionVoter::PLAY, $session));
        self::assertTrue($this->isGranted($this->athlete, WorkoutSessionVoter::LOG, $session));
        self::assertFalse($this->isGranted($this->coach, WorkoutSessionVoter::LOG, $session), 'The coach only looks.');
        self::assertFalse($this->isGranted($this->otherCoach, WorkoutSessionVoter::LOG, $session));
    }

    public function testOnlyTheAthleteGivesFeedbackOnceTheSessionIsCompleted(): void
    {
        $session = $this->session($this->day($this->athlete, $this->coach));
        self::assertFalse($this->isGranted($this->athlete, WorkoutSessionVoter::FEEDBACK, $session), 'Not before the end.');

        $session->finish(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::assertTrue($this->isGranted($this->athlete, WorkoutSessionVoter::FEEDBACK, $session));
        self::assertFalse($this->isGranted($this->athlete, WorkoutSessionVoter::PLAY, $session), 'Nothing more to play.');
        self::assertFalse($this->isGranted($this->coach, WorkoutSessionVoter::FEEDBACK, $session), 'The coach only reads it.');
        self::assertFalse($this->isGranted($this->otherCoach, WorkoutSessionVoter::FEEDBACK, $session));
    }

    public function testTheAthleteCorrectsForTwentyFourHoursAfterTheEndThenTheSessionIsFrozen(): void
    {
        $session = $this->session($this->day($this->athlete, $this->coach));
        $session->finish(new \DateTimeImmutable('2026-12-07 19:00'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        foreach (['2026-12-08 18:00' => true, '2026-12-08 18:59:59' => true, '2026-12-08 19:00' => false, '2026-12-08 20:00' => false] as $now => $granted) {
            self::mockTime($now);
            foreach ([WorkoutSessionVoter::LOG, WorkoutSessionVoter::FEEDBACK] as $attribute) {
                self::assertSame($granted, $this->isGranted($this->athlete, $attribute, $session), $attribute.' at '.$now);
                self::assertFalse($this->isGranted($this->coach, $attribute, $session), 'The coach only reads it.');
            }
            self::assertFalse($this->isGranted($this->athlete, WorkoutSessionVoter::PLAY, $session));
        }
    }

    public function testAnAbandonedSessionIsNotCorrected(): void
    {
        $session = $this->session($this->day($this->athlete, $this->coach));
        $session->abandon(new \DateTimeImmutable());

        self::assertFalse($this->isGranted($this->athlete, WorkoutSessionVoter::LOG, $session));
        self::assertFalse($this->isGranted($this->athlete, WorkoutSessionVoter::FEEDBACK, $session));
    }

    public function testOnlyTheCoachWhoReadsACompletedSessionCommentsIt(): void
    {
        $session = $this->session($this->day($this->athlete, $this->coach));
        self::assertFalse($this->isGranted($this->coach, WorkoutSessionVoter::COMMENT, $session), 'Not before its end.');

        $session->finish(new \DateTimeImmutable());
        self::assertTrue($this->isGranted($this->coach, WorkoutSessionVoter::COMMENT, $session));
        foreach ([$this->athlete, $this->otherCoach, $this->otherAthlete] as $other) {
            self::assertFalse($this->isGranted($other, WorkoutSessionVoter::COMMENT, $session));
        }

        $own = $this->session($this->day($this->coach, $this->coach));
        $own->finish(new \DateTimeImmutable());
        self::assertFalse($this->isGranted($this->coach, WorkoutSessionVoter::COMMENT, $own), 'Nobody comments their own session.');
    }

    public function testAFormerCoachNoLongerComments(): void
    {
        $session = $this->session($this->day($this->athlete, $this->coach));
        $session->finish(new \DateTimeImmutable());
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getRepository(CoachAthlete::class)->findOneBy(['coach' => $this->coach, 'athlete' => $this->athlete])?->end();
        $em->flush();

        self::assertFalse($this->isGranted($this->coach, WorkoutSessionVoter::COMMENT, $session));
    }

    public function testACoachPlaysTheirOwnProgram(): void
    {
        $session = $this->session($this->day($this->coach, $this->coach));

        self::assertTrue($this->isGranted($this->coach, WorkoutSessionVoter::LOG, $session));
        self::assertFalse($this->isGranted($this->otherCoach, WorkoutSessionVoter::VIEW, $session));
    }

    private function day(User $athlete, User $author, bool $active = true, bool $published = true): ProgramDay
    {
        $program = new Program($athlete, $author, 'Program', new \DateTimeImmutable('today'));
        $week = $program->addWeek();
        if ($published) {
            $week->publish();
        }
        $day = $week->addDay('Upper');
        if ($active) {
            // One active program per athlete: archive the previous ones of this test.
            foreach (self::getContainer()->get(EntityManagerInterface::class)->getRepository(Program::class)->findBy(['athlete' => $athlete]) as $previous) {
                $previous->archive();
            }
            self::getContainer()->get(EntityManagerInterface::class)->flush();
            $program->activate();
        }
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        return $day;
    }

    private function session(ProgramDay $day): WorkoutSession
    {
        $session = WorkoutSession::start($day, 1, new \DateTimeImmutable());
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($session);
        $em->flush();

        return $session;
    }

    private function isGranted(User $viewer, string $attribute, mixed $subject): bool
    {
        self::authenticateAs($viewer);

        return self::getContainer()->get(AuthorizationCheckerInterface::class)->isGranted($attribute, $subject);
    }
}
