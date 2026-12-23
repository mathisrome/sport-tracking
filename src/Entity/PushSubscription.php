<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PushSubscriptionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A device (a browser, or the app on a home screen) that receives a user's notifications (§5.7): the address
 * its push service gave it, and the keys that encrypt what is sent there. Written by PushDevices only.
 *
 * The endpoint is too long for a MariaDB unique index: its hash carries it.
 */
#[ORM\Entity(repositoryClass: PushSubscriptionRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_PUSH_SUBSCRIPTION_ENDPOINT', fields: ['endpointHash'])]
class PushSubscription
{
    public const int ENDPOINT_MAX_LENGTH = 2048;
    private const int USER_AGENT_MAX_LENGTH = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: self::ENDPOINT_MAX_LENGTH)]
    private string $endpoint;

    #[ORM\Column(length: 64)]
    private string $endpointHash;

    #[ORM\Column(length: 100)]
    private string $p256dhKey;

    #[ORM\Column(length: 50)]
    private string $authKey;

    #[ORM\Column(length: self::USER_AGENT_MAX_LENGTH, nullable: true)]
    private ?string $userAgent;

    /** The last time the device gave its address: when it was turned on, then at each login. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $registeredAt;

    public function __construct(User $user, string $endpoint, string $p256dhKey, string $authKey, ?string $userAgent, \DateTimeImmutable $now)
    {
        $this->endpoint = $endpoint;
        $this->endpointHash = self::hash($endpoint);
        $this->register($user, $p256dhKey, $authKey, $userAgent, $now);
    }

    public static function hash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /**
     * The device gave its address again, maybe for someone else logged in on it since: it is theirs alone.
     */
    public function register(User $user, string $p256dhKey, string $authKey, ?string $userAgent, \DateTimeImmutable $now): void
    {
        $this->user = $user;
        $this->p256dhKey = $p256dhKey;
        $this->authKey = $authKey;
        $this->userAgent = null === $userAgent ? null : mb_substr(mb_scrub($userAgent), 0, self::USER_AGENT_MAX_LENGTH);
        $this->registeredAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function getP256dhKey(): string
    {
        return $this->p256dhKey;
    }

    public function getAuthKey(): string
    {
        return $this->authKey;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function getRegisteredAt(): \DateTimeImmutable
    {
        return $this->registeredAt;
    }
}
