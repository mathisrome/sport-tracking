<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Enum\Locale;
use App\Repository\UserRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Deletes the accounts nobody has used for two years (GDPR: data isn't kept for ever), after a mail sent at
 * least 30 days before. Run every day (App\Command\DeleteInactiveAccountsCommand). Using the app in the
 * meantime cancels everything (ActivityRecorder). Which accounts are never concerned:
 * UserRepository::findInactiveSince().
 */
final readonly class InactiveAccounts
{
    private const string INACTIVITY = '2 years';
    private const string NOTICE = '30 days';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private AccountEraser $accountEraser,
        // Not the MailerInterface, which queues: the notice starts once the mail server has taken the mail.
        private TransportInterface $mailTransport,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Announces their deletion to the accounts that reach two years in 30 days or less.
     *
     * @return int the number of mails sent
     */
    public function warn(\DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        $limit = $now->modify('-'.self::INACTIVITY)->modify('+'.self::NOTICE);

        return $this->process($limit, function (User $user) use ($now): bool {
            if ($user->getInactivityWarnedAt() instanceof \DateTimeImmutable) {
                return false;
            }

            try {
                $this->mailTransport->send($this->warning($user, $now));
            } catch (TransportExceptionInterface $exception) {
                // Not warned, so not deleted: tried again the next day.
                $this->logger->error('The inactivity warning of user {id} was not sent.', ['id' => $user->getId(), 'exception' => $exception]);

                return false;
            }
            $user->markInactivityWarned($now);

            return true;
        });
    }

    /**
     * Deletes the accounts unused for two years and warned at least 30 days ago.
     *
     * @return int the number of accounts deleted
     */
    public function delete(\DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        $warnedBefore = $now->modify('-'.self::NOTICE);

        return $this->process($now->modify('-'.self::INACTIVITY), function (User $user) use ($warnedBefore): bool {
            $warnedAt = $user->getInactivityWarnedAt();
            if (!$warnedAt instanceof \DateTimeImmutable || $warnedAt > $warnedBefore) {
                return false;
            }

            $this->accountEraser->erase($user);

            return true;
        });
    }

    /**
     * Runs $action on each account unused since $limit, its row read again and locked: a login at the same
     * moment either comes first, and the account is skipped, or waits for the end.
     *
     * @param \Closure(User): bool $action whether it did something
     */
    private function process(\DateTimeImmutable $limit, \Closure $action): int
    {
        $count = 0;
        foreach ($this->userRepository->findInactiveSince($limit) as $user) {
            $done = $this->entityManager->wrapInTransaction(function () use ($user, $limit, $action): bool {
                $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);

                return $user->isActive() && $user->getLastActiveAt() <= $limit && $action($user);
            });
            $count += (int) $done;
        }

        return $count;
    }

    private function warning(User $user, \DateTimeImmutable $now): TemplatedEmail
    {
        $locale = Locale::ofProfile($user->getLocale())->value;

        return new TemplatedEmail()
            ->to(new Address((string) $user->getEmail(), $user->getDisplayName()))
            ->subject($this->translator->trans('inactivity.email.subject', locale: $locale))
            ->locale($locale)
            ->htmlTemplate('email/inactivity.html.twig')
            ->textTemplate('email/inactivity.txt.twig')
            ->context([
                'last_active_at' => $user->getLastActiveAt(),
                'deletion_at' => max($user->getLastActiveAt()->modify('+'.self::INACTIVITY), $now->modify('+'.self::NOTICE)),
            ]);
    }
}
