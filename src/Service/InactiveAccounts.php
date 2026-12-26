<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Enum\Locale;
use App\Repository\UserRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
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
        private ManagerRegistry $managerRegistry,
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

        return $this->process($limit, fn (User $user): bool => $this->entityManager->wrapInTransaction(function () use ($user, $limit, $now): bool {
            // Read again and locked: a login at the same moment either comes first, and the account is skipped, or waits.
            $this->entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
            if (!$this->isInactiveSince($user, $limit) || $user->getInactivityWarnedAt() instanceof \DateTimeImmutable) {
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
        }));
    }

    /**
     * Deletes the accounts unused for two years and warned at least 30 days ago.
     *
     * @return int the number of accounts deleted
     */
    public function delete(\DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        $limit = $now->modify('-'.self::INACTIVITY);
        $warnedBefore = $now->modify('-'.self::NOTICE);

        return $this->process($limit, fn (User $user): bool => $this->accountEraser->erase($user, function (User $user) use ($limit, $warnedBefore): bool {
            $warnedAt = $user->getInactivityWarnedAt();

            return $this->isInactiveSince($user, $limit) && $warnedAt instanceof \DateTimeImmutable && $warnedAt <= $warnedBefore;
        }));
    }

    /**
     * Runs $action on each account unused since $limit. One that fails is logged and doesn't stop the others.
     *
     * @param \Closure(User): bool $action whether it did something
     */
    private function process(\DateTimeImmutable $limit, \Closure $action): int
    {
        $ids = array_map(static fn (User $user): ?int => $user->getId(), $this->userRepository->findInactiveSince($limit));

        $count = 0;
        foreach ($ids as $id) {
            try {
                $user = $this->userRepository->find($id);
                if ($user instanceof User && $action($user)) {
                    ++$count;
                }
            } catch (\Throwable $exception) {
                $this->logger->error('The inactive account {id} could not be handled.', ['id' => $id, 'exception' => $exception]);
                // A failed transaction closes the entity manager.
                $this->managerRegistry->resetManager();
            }
        }

        return $count;
    }

    private function isInactiveSince(User $user, \DateTimeImmutable $limit): bool
    {
        return $user->isActive() && $user->getLastActiveAt() <= $limit;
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
