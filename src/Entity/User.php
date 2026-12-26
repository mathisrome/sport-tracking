<?php

namespace App\Entity;

use App\Enum\Locale;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use App\Enum\Role;
use App\Enum\WeightUnit;
use App\Repository\UserRepository;
use Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const string ROLE_ADMIN = 'ROLE_ADMIN';
    public const string ROLE_COACH = 'ROLE_COACH';
    /** A "sportif": the person practising and logging their training. */
    public const string ROLE_ATHLETE = 'ROLE_ATHLETE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private ?string $email = null; // @phpstan-ignore doctrine.columnType (null only before the form binds it)

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null; // @phpstan-ignore doctrine.columnType (null only before the password is hashed)

    /** Preferred interface language; null = follow the browser (Accept-Language). */
    #[ORM\Column(length: 2, nullable: true, enumType: Locale::class)]
    private ?Locale $locale = null;

    /** Unit loads are typed and displayed in (§8). */
    #[ORM\Column(length: 2, enumType: WeightUnit::class, options: ['default' => WeightUnit::Kg->value])]
    private WeightUnit $weightUnit = WeightUnit::Kg;

    /** Null until the user fills in their profile (accounts created before §6.1). */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $lastName = null;

    /** Profile photo, a file name in the avatars directory (App\Service\AvatarStorage). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $avatarPath = null;

    /** Session preference (§5.7): start the prescribed rest as soon as a set is validated. */
    #[ORM\Column(options: ['default' => false])]
    private bool $autoStartRest = false;

    /** Session preference: the athlete makes the RPE of their work sets mandatory for themself. Their coach may too (App\Service\RpeRequirement). */
    #[ORM\Column(options: ['default' => false])]
    private bool $rpeRequired = false;

    /**
     * Channels chosen per NotificationEvent (§8); an event missing here uses its default channels.
     *
     * @var array<string, list<string>> event value => channel values
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
    private array $notificationPrefs = [];

    /** A deactivated account can no longer log in (§6.4, App\Security\UserChecker). */
    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** Whether the app may keep what they say about their body (App\Service\HealthDataConsent); null until they answer. */
    #[ORM\Column(nullable: true)]
    private ?bool $healthDataConsent = null;

    /** When they last answered: the proof of the consent (GDPR, art. 7). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $healthDataConsentAnsweredAt = null;

    /**
     * Last day the person used the app (App\Service\ActivityRecorder). The database default gives an account
     * created before this column, or by hand in SQL, a date to count from: never an account already inactive.
     */
    #[ORM\Column(options: ['default' => new CurrentTimestamp()])]
    private \DateTimeImmutable $lastActiveAt;

    /** When the mail announcing the deletion for inactivity left (App\Service\InactiveAccounts); any use clears it. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $inactivityWarnedAt = null;

    public function __construct()
    {
        $this->lastActiveAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    /**
     * The user's main role (translatable through |trans).
     */
    public function getRole(): Role
    {
        $roles = $this->getRoles();

        return match (true) {
            \in_array(self::ROLE_ADMIN, $roles, true) => Role::Admin,
            \in_array(self::ROLE_COACH, $roles, true) => Role::Coach,
            default => Role::Athlete,
        };
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getLocale(): ?Locale
    {
        return $this->locale;
    }

    public function setLocale(?Locale $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getWeightUnit(): WeightUnit
    {
        return $this->weightUnit;
    }

    public function setWeightUnit(WeightUnit $weightUnit): static
    {
        $this->weightUnit = $weightUnit;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    /**
     * "First Last" when filled in, else the local part of the email.
     */
    public function getDisplayName(): string
    {
        $fullName = trim(($this->firstName ?? '').' '.($this->lastName ?? ''));

        return '' !== $fullName ? $fullName : explode('@', (string) $this->email)[0];
    }

    /**
     * Two letters for the avatar fallback: initials of the names, else the start of the email.
     */
    public function getInitials(): string
    {
        $initials = mb_substr($this->firstName ?? '', 0, 1).mb_substr($this->lastName ?? '', 0, 1);

        return mb_strtoupper('' !== $initials ? $initials : mb_substr($this->getDisplayName(), 0, 2));
    }

    public function getAvatarPath(): ?string
    {
        return $this->avatarPath;
    }

    public function setAvatarPath(?string $avatarPath): static
    {
        $this->avatarPath = $avatarPath;

        return $this;
    }

    public function isAutoStartRest(): bool
    {
        return $this->autoStartRest;
    }

    public function setAutoStartRest(bool $autoStartRest): static
    {
        $this->autoStartRest = $autoStartRest;

        return $this;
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

    /**
     * @return list<NotificationChannel>
     */
    public function getNotificationChannels(NotificationEvent $event): array
    {
        if (!\array_key_exists($event->value, $this->notificationPrefs)) {
            return $event->defaultChannels();
        }

        return array_values(array_filter(array_map(
            NotificationChannel::tryFrom(...),
            $this->notificationPrefs[$event->value],
        )));
    }

    /**
     * @param list<NotificationChannel> $channels empty = no notification for this event
     */
    public function setNotificationChannels(NotificationEvent $event, array $channels): static
    {
        $this->notificationPrefs[$event->value] = array_values(array_unique(array_map(
            static fn (NotificationChannel $channel): string => $channel->value,
            $channels,
        )));

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * The person could not log in while deactivated: a warning sent before no longer counts.
     */
    public function setActive(bool $active): static
    {
        $this->active = $active;
        $this->inactivityWarnedAt = null;

        return $this;
    }

    public function getLastActiveAt(): \DateTimeImmutable
    {
        return $this->lastActiveAt;
    }

    public function getInactivityWarnedAt(): ?\DateTimeImmutable
    {
        return $this->inactivityWarnedAt;
    }

    /**
     * The person uses the app: they keep their account, whatever was announced.
     */
    public function recordActivity(\DateTimeImmutable $now): static
    {
        $this->lastActiveAt = $now;
        $this->inactivityWarnedAt = null;

        return $this;
    }

    public function markInactivityWarned(\DateTimeImmutable $now): static
    {
        $this->inactivityWarnedAt = $now;

        return $this;
    }

    public function answerHealthDataConsent(bool $given, \DateTimeImmutable $at): static
    {
        $this->healthDataConsent = $given;
        $this->healthDataConsentAnsweredAt = $at;

        return $this;
    }

    /**
     * False as long as they haven't answered: nothing is kept without a clear yes.
     */
    public function hasHealthDataConsent(): bool
    {
        return true === $this->healthDataConsent;
    }

    /**
     * Null until they answer.
     */
    public function getHealthDataConsentAnsweredAt(): ?\DateTimeImmutable
    {
        return $this->healthDataConsentAnsweredAt;
    }

    /**
     * Compares the session user with the one reloaded on each request: when they differ, the firewall
     * logs the user out. Same checks as Symfony's default (password, roles, identifier), plus the
     * deactivation by an admin (§6.4).
     *
     * @param UserInterface $user the reloaded user
     */
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self || !$user->isActive()) {
            return false;
        }

        // The session copy holds the CRC32C of the hash (__serialize()), an unserialized one the hash itself.
        $password = (string) $user->getPassword();
        if (null !== $this->password && $this->password !== $password && hash('crc32c', $password) !== $this->password) {
            return false;
        }

        $roles = $this->getRoles();
        $reloadedRoles = $user->getRoles();
        sort($roles);
        sort($reloadedRoles);

        return $roles === $reloadedRoles && $this->getUserIdentifier() === $user->getUserIdentifier();
    }

    /**
     * Ensure the session doesn't contain actual password hashes by CRC32C-hashing them, as supported since Symfony 7.3.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }
}
