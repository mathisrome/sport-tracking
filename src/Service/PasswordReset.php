<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Enum\Locale;
use App\Message\PasswordForgotten;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\TooManyPasswordRequestsException;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * "Forgot your password" (§6.1): a mail with a link, then a new password. The link works once, for an hour.
 *
 * Whoever asks learns nothing about the account: the request only queues a message, whatever the email, and the
 * worker looks the account up.
 */
final readonly class PasswordReset
{
    /** How long a link works, in seconds (config/packages/reset_password.yaml). */
    public const int LINK_LIFETIME = 3600;
    /** An account gets one mail at most in this time, in seconds. */
    public const int THROTTLE = 900;

    /**
     * @param ResetPasswordHelperInterface<User> $resetPasswordHelper
     */
    public function __construct(
        private ResetPasswordHelperInterface $resetPasswordHelper,
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private PushDevices $pushDevices,
        private MessageBusInterface $messageBus,
        // Not the MailerInterface, which queues: the link would be readable in the queue's table.
        private TransportInterface $mailTransport,
        private TranslatorInterface $translator,
    ) {
    }

    public function request(string $email): void
    {
        $this->messageBus->dispatch(new PasswordForgotten($email));
    }

    /**
     * Mails a link to the account with this email, in the language of its profile. Sends nothing without an account,
     * to a deactivated one, or when a link has just been sent.
     */
    public function sendLink(string $email): void
    {
        $user = $this->userRepository->findOneByEmailIgnoringCase($email);
        if (!$user instanceof User || !$user->isActive()) {
            return;
        }

        try {
            $token = $this->resetPasswordHelper->generateResetToken($user)->getToken();
        } catch (TooManyPasswordRequestsException) {
            return;
        }

        $locale = Locale::ofProfile($user->getLocale())->value;
        try {
            $this->mailTransport->send(new TemplatedEmail()
                ->to(new Address((string) $user->getEmail(), $user->getDisplayName()))
                ->subject($this->translator->trans('reset_password.email.subject', locale: $locale))
                ->locale($locale)
                ->htmlTemplate('email/reset_password.html.twig')
                ->textTemplate('email/reset_password.txt.twig')
                ->context(['token' => $token, 'link_minutes' => self::LINK_LIFETIME / 60]));
        } catch (TransportExceptionInterface $exception) {
            // Messenger tries again: a link nobody received must not hold the next one back.
            $this->resetPasswordHelper->removeResetRequest($token);

            throw $exception;
        }
    }

    /**
     * The account a link is for, null when the link is unknown, expired or already used.
     */
    public function findUser(string $token): ?User
    {
        try {
            return $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        } catch (ResetPasswordExceptionInterface) {
            return null;
        }
    }

    /**
     * Changes the password of the account findUser() gave for this link. Its other links stop working too, and its
     * open sessions are closed (User::isEqualTo()), so its devices are no longer notified.
     */
    public function changePassword(string $token, User $user, string $newPassword): void
    {
        $this->entityManager->wrapInTransaction(function () use ($token, $user, $newPassword): void {
            $this->resetPasswordHelper->removeResetRequest($token);
            $user->setPassword($this->passwordHasher->hashPassword($user, $newPassword));
            $this->pushDevices->forgetOthers($user, null);
        });
    }
}
