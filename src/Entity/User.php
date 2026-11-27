<?php

namespace App\Entity;

use App\Enum\Locale;
use App\Enum\WeightUnit;
use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Translation\TranslatableMessage;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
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
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;

    /** Preferred interface language; null = follow the browser (Accept-Language). */
    #[ORM\Column(length: 2, nullable: true, enumType: Locale::class)]
    private ?Locale $locale = null;

    /** Unit loads are typed and displayed in (§8). */
    #[ORM\Column(length: 2, enumType: WeightUnit::class, options: ['default' => WeightUnit::Kg->value])]
    private WeightUnit $weightUnit = WeightUnit::Kg;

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
     * Translatable label of the user's main role.
     */
    public function getRoleLabel(): TranslatableMessage
    {
        $roles = $this->getRoles();

        return match (true) {
            \in_array(self::ROLE_ADMIN, $roles, true) => new TranslatableMessage('user.role.admin'),
            \in_array(self::ROLE_COACH, $roles, true) => new TranslatableMessage('user.role.coach'),
            default => new TranslatableMessage('user.role.athlete'),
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
