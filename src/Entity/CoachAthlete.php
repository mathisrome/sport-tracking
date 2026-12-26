<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CoachAthleteStatus;
use App\Repository\CoachAthleteRepository;
use App\Validator\OneActiveCoachPerAthlete;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Link between a coach and an athlete (§3, §5.1).
 *
 * The invitation is created before the athlete may even have an account (MCD §4.1): it is
 * addressed to an email and carries a token, and the athlete is only set on acceptance.
 *
 * Rules (§3), enforced by the Validator and, as a last resort, by the database:
 * - an athlete has 0 or 1 active coach (unique index UNIQ_COACH_ATHLETE_ACTIVE_ATHLETE on active_athlete_id);
 * - a coach can be coached by another coach, but not by themselves (CHECK CHK_COACH_ATHLETE_NOT_SELF,
 *   declared in the migration: the ORM mapping cannot express it).
 *
 * MariaDB has no partial index: the unique index is on activeAthlete, the athlete while the link is
 * active, else NULL.
 */
#[ORM\Entity(repositoryClass: CoachAthleteRepository::class)]
#[ORM\UniqueConstraint(name: self::UNIQUE_ACTIVE_ATHLETE, fields: ['activeAthlete'])]
#[ORM\UniqueConstraint(name: 'UNIQ_COACH_ATHLETE_TOKEN', fields: ['token'])]
#[OneActiveCoachPerAthlete]
#[Assert\Expression(
    'this.getAthlete() !== this.getCoach()',
    message: 'coach_athlete.self_coaching',
)]
class CoachAthlete
{
    public const string UNIQUE_ACTIVE_ATHLETE = 'UNIQ_COACH_ATHLETE_ACTIVE_ATHLETE';
    public const string CHECK_NOT_SELF = 'CHK_COACH_ATHLETE_NOT_SELF';

    /** How long the link of an invitation works once sent (§6.1). */
    public const int INVITATION_DAYS = 7;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $coach;

    /** Null until the invitation is accepted. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?User $athlete = null;

    /**
     * The athlete while the link is active, else null: only carries UNIQUE_ACTIVE_ATHLETE (NULLs never
     * collide). Kept in step by the methods that change the status or the athlete.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?User $activeAthlete = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'user.email.required')]
    #[Assert\Email(message: 'user.email.invalid')]
    private string $invitedEmail;

    /** Secret of the invitation link (§6.1). */
    #[ORM\Column(length: 64)]
    private string $token;

    #[ORM\Column(length: 10, enumType: CoachAthleteStatus::class)]
    private CoachAthleteStatus $status = CoachAthleteStatus::Pending;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $invitedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endedAt = null;

    /** The coach makes the RPE of the athlete's work sets mandatory, while the link is active (App\Service\RpeRequirement). */
    #[ORM\Column(options: ['default' => false])]
    private bool $rpeRequired = false;

    public function __construct(User $coach, string $invitedEmail, ?\DateTimeImmutable $invitedAt = null)
    {
        $this->coach = $coach;
        $this->invitedEmail = $invitedEmail;
        $this->token = bin2hex(random_bytes(32));
        $this->invitedAt = $invitedAt ?? new \DateTimeImmutable();
    }

    /**
     * The invited person accepts: the link becomes active. Validate the entity afterwards,
     * the athlete may already have an active coach.
     */
    public function accept(User $athlete, ?\DateTimeImmutable $acceptedAt = null): static
    {
        if (CoachAthleteStatus::Pending !== $this->status) {
            throw new \LogicException(\sprintf('Only a pending invitation can be accepted, this one is "%s".', $this->status->value));
        }

        $this->athlete = $athlete;
        $this->status = CoachAthleteStatus::Active;
        $this->activeAthlete = $athlete;
        $this->acceptedAt = $acceptedAt ?? new \DateTimeImmutable();

        return $this;
    }

    /**
     * The coach removes the athlete, cancels the invitation, or the athlete leaves.
     */
    public function end(?\DateTimeImmutable $endedAt = null): static
    {
        if (CoachAthleteStatus::Ended === $this->status) {
            throw new \LogicException('This coach/athlete link has already ended.');
        }

        $this->status = CoachAthleteStatus::Ended;
        $this->activeAthlete = null;
        $this->endedAt = $endedAt ?? new \DateTimeImmutable();

        return $this;
    }

    /**
     * Whether the coach may read $session: launched since the link was accepted, on a program they wrote
     * for the athlete. What the athlete did before, alone or with another coach stays theirs (§3).
     * CoachAthleteRepository::whereSessionFollowedBy() says the same for a query.
     */
    public function covers(WorkoutSession $session): bool
    {
        return $this->isActive()
            && $session->getAthlete() === $this->athlete
            && $session->getProgram()->isAuthoredBy($this->coach)
            && $this->acceptedAt instanceof \DateTimeImmutable
            && $this->acceptedAt <= $session->getStartedAt();
    }

    public function isActive(): bool
    {
        return CoachAthleteStatus::Active === $this->status;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCoach(): User
    {
        return $this->coach;
    }

    public function getAthlete(): ?User
    {
        return $this->athlete;
    }

    public function getInvitedEmail(): string
    {
        return $this->invitedEmail;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getStatus(): CoachAthleteStatus
    {
        return $this->status;
    }

    public function getInvitedAt(): \DateTimeImmutable
    {
        return $this->invitedAt;
    }

    /** When the invitation link stops working. */
    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->invitedAt->modify(\sprintf('+%d days', self::INVITATION_DAYS));
    }

    /** An invitation nobody answered in time: its link no longer works, the coach can invite again. */
    public function isExpired(): bool
    {
        return CoachAthleteStatus::Pending === $this->status && $this->getExpiresAt() <= new \DateTimeImmutable();
    }

    public function getAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function isRpeRequired(): bool
    {
        return $this->rpeRequired;
    }

    public function setRpeRequired(bool $rpeRequired): static
    {
        $this->rpeRequired = $rpeRequired;

        return $this;
    }
}
