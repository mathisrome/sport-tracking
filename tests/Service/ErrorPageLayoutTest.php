<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\ErrorPageLayout;
use App\Tests\Support\AuthenticatesAs;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class ErrorPageLayoutTest extends KernelTestCase
{
    use AuthenticatesAs;

    public function testVisitorGetsTheCenteredLayout(): void
    {
        self::bootKernel();

        self::assertSame(ErrorPageLayout::ANONYMOUS, self::getContainer()->get(ErrorPageLayout::class)->template(404));
    }

    public function testLoggedInUserKeepsTheSidebar(): void
    {
        self::bootKernel();
        self::authenticateAs(new User()->setEmail('layout@error-page.test')->setRoles([User::ROLE_ATHLETE]));

        self::assertSame(ErrorPageLayout::AUTHENTICATED, self::getContainer()->get(ErrorPageLayout::class)->template(404));
    }

    public function testServerErrorAlwaysGetsTheCenteredLayout(): void
    {
        self::bootKernel();
        self::authenticateAs(new User()->setEmail('layout@error-page.test')->setRoles([User::ROLE_ATHLETE]));

        self::assertSame(ErrorPageLayout::ANONYMOUS, self::getContainer()->get(ErrorPageLayout::class)->template(500));
    }

    public function testUserThatCannotBeLoadedGetsTheCenteredLayout(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willThrowException(new \RuntimeException('database unreachable'));

        self::assertSame(ErrorPageLayout::ANONYMOUS, new ErrorPageLayout($security)->template(403));
    }
}
