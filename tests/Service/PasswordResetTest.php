<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\ProfileData;
use App\Entity\User;
use App\Enum\Locale;
use App\Repository\PushSubscriptionRepository;
use App\Repository\ResetPasswordRequestRepository;
use App\Service\PasswordReset;
use App\Service\ProfileEditor;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\RegistersPushDevices;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * The parts of "forgot your password" its pages don't show (App\Tests\Controller\ResetPasswordControllerTest has the rest).
 */
final class PasswordResetTest extends KernelTestCase
{
    use CreatesUsers;
    use RegistersPushDevices;

    private const string EMAIL = 'athlete@password-reset.test';

    private User $user;

    protected function setUp(): void
    {
        $this->user = self::createUser(self::EMAIL, [User::ROLE_ATHLETE]);
    }

    public function testARefusedMailLeavesTheNextTryPossible(): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willThrowException(new TransportException('Down.'));
        self::getContainer()->set(TransportInterface::class, $transport);

        try {
            self::getContainer()->get(PasswordReset::class)->sendLink(self::EMAIL);
            self::fail('Messenger must see the failure, to try again.');
        } catch (TransportException) {
        }

        self::assertNull(self::getContainer()->get(ResetPasswordRequestRepository::class)->getMostRecentNonExpiredRequestDate($this->user));
    }

    public function testTheCapitalsOfTheEmailDoNotMatterButTheExactAccountComesFirst(): void
    {
        $capitals = 'Athlete@Password-Reset.test';
        self::deleteUser($capitals);
        self::assertSame(self::EMAIL, $this->recipient($capitals));

        self::createUser($capitals, [User::ROLE_ATHLETE]);
        self::assertSame($capitals, $this->recipient($capitals));
        self::deleteUser($capitals);
    }

    public function testChangingThePasswordForgetsTheDevices(): void
    {
        self::registerDevice($this->user, 'password-reset-phone');
        $token = $this->sendLink();

        self::getContainer()->get(PasswordReset::class)->changePassword($token, $this->user, 'a-brand-new-password');

        self::assertSame([], self::getContainer()->get(PushSubscriptionRepository::class)->findForUser($this->user));
    }

    /**
     * @param array{email?: string, newPassword?: string} $change
     */
    #[DataProvider('profileChanges')]
    public function testAProfileChangeStopsTheLinksSentBefore(array $change, bool $stillWorks): void
    {
        $token = $this->sendLink();
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get(RequestStack::class)->push($request);

        $data = ProfileData::fromUser($this->user, Locale::Fr);
        $data->email = $change['email'] ?? $data->email;
        $data->newPassword = $change['newPassword'] ?? null;
        self::deleteUser('moved@password-reset.test');
        self::getContainer()->get(ProfileEditor::class)->save($this->user, $data);

        self::assertSame($stillWorks ? $this->user : null, self::getContainer()->get(PasswordReset::class)->findUser($token));
    }

    /**
     * @return iterable<string, array{array{email?: string, newPassword?: string}, bool}>
     */
    public static function profileChanges(): iterable
    {
        yield 'another email' => [['email' => 'moved@password-reset.test'], false];
        yield 'another password' => [['newPassword' => 'a-brand-new-password'], false];
        yield 'neither' => [[], true];
    }

    /** Who gets the mail when someone types this email. */
    private function recipient(string $typed): string
    {
        self::getContainer()->get(PasswordReset::class)->sendLink($typed);
        $mails = self::getMailerMessages();
        $mail = end($mails);
        self::assertInstanceOf(TemplatedEmail::class, $mail);

        return $mail->getTo()[0]->getAddress();
    }

    /** Returns the token of the link mailed. */
    private function sendLink(): string
    {
        self::getContainer()->get(PasswordReset::class)->sendLink(self::EMAIL);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $mail);

        self::assertSame(1, preg_match('#/reset-password/([0-9a-zA-Z]{40})\s#', (string) $mail->getTextBody(), $matches));

        return $matches[1];
    }
}
