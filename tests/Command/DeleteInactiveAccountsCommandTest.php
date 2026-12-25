<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class DeleteInactiveAccountsCommandTest extends KernelTestCase
{
    use CreatesUsers;

    protected function tearDown(): void
    {
        self::deleteUser('warned@delete-inactive.test');
        self::deleteUser('unwarned@delete-inactive.test');
        parent::tearDown();
    }

    public function testItDeletesTheWarnedAccountsAndWarnsTheOthers(): void
    {
        $application = new Application(self::bootKernel());
        self::createUser('warned@delete-inactive.test', [User::ROLE_ATHLETE])
            ->recordActivity(new \DateTimeImmutable('-3 years'))
            ->markInactivityWarned(new \DateTimeImmutable('-31 days'));
        self::createUser('unwarned@delete-inactive.test', [User::ROLE_ATHLETE])->recordActivity(new \DateTimeImmutable('-3 years'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $tester = new CommandTester($application->find('app:accounts:delete-inactive'));

        self::assertSame(0, $tester->execute([]));
        $userRepository = self::getContainer()->get(UserRepository::class);
        self::assertNull($userRepository->findOneBy(['email' => 'warned@delete-inactive.test']));
        self::assertNotNull($userRepository->findOneBy(['email' => 'unwarned@delete-inactive.test'])?->getInactivityWarnedAt());
    }

    public function testTheWorkerRunsItEveryDay(): void
    {
        $tester = new CommandTester(new Application(self::bootKernel())->find('debug:scheduler'));
        $tester->execute(['schedule' => ['default']]);

        self::assertMatchesRegularExpression('/every 1 day.*app:accounts:delete-inactive/', $tester->getDisplay());
    }
}
