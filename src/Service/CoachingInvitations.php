<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\Locale;
use App\Repository\CoachAthleteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Coach ↔ athlete invitations (§3, §6.1, C6): a coach invites an email, the person follows the
 * link from the mail and accepts with their account, or creates one; either side can end the link.
 *
 * The link carries the invitation's secret token (CoachAthlete::$token, 256 random bits, single use:
 * it only opens a pending invitation, for CoachAthlete::INVITATION_DAYS days).
 */
final readonly class CoachingInvitations
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CoachAthleteRepository $coachAthleteRepository,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private LocaleSwitcher $localeSwitcher,
        private ValidatorInterface $validator,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    /**
     * Records the invitation and mails its link, in the coach's current language (the invitee may
     * have no account, hence no language of their own). It replaces their expired invitations to this email.
     */
    public function invite(User $coach, string $email): CoachAthlete
    {
        foreach ($this->coachAthleteRepository->findExpiredForCoachAndEmail($coach, $email) as $expired) {
            $expired->end();
        }

        $link = new CoachAthlete($coach, $email);
        $this->entityManager->persist($link);
        $this->entityManager->flush();

        $locale = $this->currentLocale()->value;
        $coachName = $coach->getDisplayName();
        $this->mailer->send(new TemplatedEmail()
            ->to($link->getInvitedEmail())
            ->replyTo(new Address((string) $coach->getEmail(), $coachName))
            ->subject($this->translator->trans('invitation.email.subject', ['%coach%' => $coachName], locale: $locale))
            ->locale($locale)
            ->htmlTemplate('email/invitation.html.twig')
            ->textTemplate('email/invitation.txt.twig')
            // Scalars only: the message is serialized for the async transport.
            ->context(['coach_name' => $coachName, 'token' => $link->getToken(), 'days' => CoachAthlete::INVITATION_DAYS]));

        return $link;
    }

    /**
     * The logged-in person accepts. Returns the refusal (nothing saved) when they already have a
     * coach (§3) or the invitation is their own, null once accepted.
     */
    public function accept(CoachAthlete $link, User $athlete): ?string
    {
        // Validated on a copy: a refused invitation stays pending, untouched.
        $violations = $this->validator->validate((clone $link)->accept($athlete));
        if (\count($violations) > 0) {
            return (string) $violations->get(0)->getMessage();
        }

        $link->accept($athlete);
        $this->entityManager->flush();

        return null;
    }

    /**
     * Creates the invitee's athlete account and accepts the invitation with it: a new account has
     * no coach yet, so nothing can refuse it.
     */
    public function register(CoachAthlete $link, RegistrationData $data): User
    {
        $user = new User()
            ->setEmail((string) $data->email)
            ->setFirstName($data->firstName)
            ->setLastName($data->lastName)
            ->setRoles([User::ROLE_ATHLETE])
            ->setLocale($this->currentLocale());
        $user->setPassword($this->passwordHasher->hashPassword($user, (string) $data->plainPassword));

        $this->entityManager->persist($user);
        $link->accept($user);
        $this->entityManager->flush();

        return $user;
    }

    /**
     * The coach removes an athlete or cancels an invitation (C6). The link is kept, ended, for history.
     */
    public function end(CoachAthlete $link): void
    {
        $link->end();
        $this->entityManager->flush();
    }

    private function currentLocale(): Locale
    {
        return Locale::resolve($this->localeSwitcher->getLocale());
    }
}
