<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\User;
use App\Repository\ExerciseRepository;
use App\Repository\ProgramExerciseRepository;
use App\Repository\SessionExerciseRepository;
use App\Repository\UserRepository;
use App\Security\Voter\UserVoter;
use App\Service\AccountEraser;
use App\Service\AvatarStorage;
use App\Tests\Support\AuthenticatesAs;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Account deletion rights (#34): a user deletes their own account only, and the platform keeps an
 * active admin.
 */
final class UserVoterTest extends KernelTestCase
{
    use AuthenticatesAs;
    use CreatesUsers;

    private User $coach;
    private User $athlete;
    private User $admin;
    private User $otherAdmin;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->coach = self::createUser('coach@user-voter.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@user-voter.test', [User::ROLE_ATHLETE]);
        $this->admin = self::createUser('admin@user-voter.test', [User::ROLE_ADMIN]);
        $this->otherAdmin = self::createUser('other-admin@user-voter.test', [User::ROLE_ADMIN]);
    }

    public function testAUserDeletesTheirOwnAccountOnly(): void
    {
        self::authenticateAs($this->coach);
        $checker = self::getContainer()->get(AuthorizationCheckerInterface::class);

        self::assertTrue($checker->isGranted(UserVoter::DELETE_ACCOUNT, $this->coach));
        self::assertFalse($checker->isGranted(UserVoter::DELETE_ACCOUNT, $this->athlete));
    }

    public function testAnAdminDeletesTheirAccountWhileAnotherActiveAdminRemains(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voteAsAdmin(otherActiveAdmins: 1));
    }

    public function testTheLastActiveAdminKeepsTheirAccount(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voteAsAdmin(otherActiveAdmins: 0));
    }

    public function testOnlyTheOtherActiveAdminsCount(): void
    {
        $userRepository = self::getContainer()->get(UserRepository::class);
        $others = $userRepository->countActiveAdminsOtherThan($this->admin);

        // Whatever the shared database holds: the other admin counts, not the admin themself nor a coach.
        self::assertGreaterThanOrEqual(1, $others);
        self::assertSame($others, $userRepository->countActiveAdminsOtherThan($this->otherAdmin));
        self::assertSame($others + 1, $userRepository->countActiveAdminsOtherThan($this->coach));

        // A deactivated admin cannot log in: they no longer count.
        $this->otherAdmin->setActive(false);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::assertSame($others - 1, $userRepository->countActiveAdminsOtherThan($this->admin));
    }

    /**
     * The admin's vote on their own deletion, with $otherActiveAdmins other active admins on the
     * platform: the shared test database may hold any number of them.
     */
    private function voteAsAdmin(int $otherActiveAdmins): int
    {
        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('countActiveAdminsOtherThan')->willReturn($otherActiveAdmins);

        $eraser = new AccountEraser(
            $this->createStub(EntityManagerInterface::class),
            $userRepository,
            $this->createStub(ExerciseRepository::class),
            $this->createStub(ProgramExerciseRepository::class),
            $this->createStub(SessionExerciseRepository::class),
            new AvatarStorage(sys_get_temp_dir(), new Packages()),
            new LockFactory(new InMemoryStore()),
        );
        $voter = new UserVoter($this->createStub(AccessDecisionManagerInterface::class), $eraser);

        return $voter->vote(new UsernamePasswordToken($this->admin, 'main', $this->admin->getRoles()), $this->admin, [UserVoter::DELETE_ACCOUNT]);
    }
}
