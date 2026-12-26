<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Locale;
use App\Enum\Muscle;
use App\Repository\ExerciseRepository;
use App\Util\BlankText;
use App\Validator\YouTubeUrl;
use App\ValueObject\YouTubeVideo;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An exercise of the library (§5.2): global (no owner, managed by the admin) or private to the
 * coach who created it (athletes' private exercises: V2, with payment).
 *
 * Names and instructions exist in French and English; at least one name is required and each
 * language falls back on the other (§8). A name is unique per owner, in each language: enforced by
 * UniqueEntity and, as a last resort, by the database. The database treats NULL owners as distinct,
 * so global exercises get their own unique indexes, on globalNameFr/En (the name while the
 * exercise is global, else NULL), kept in step by the name and owner setters. The "at least one name" rule is also a CHECK (CHK_EXERCISE_NAME), declared
 * in the migration: the ORM mapping cannot express it.
 */
#[ORM\Entity(repositoryClass: ExerciseRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_EXERCISE_OWNER_NAME_FR', fields: ['owner', 'nameFr'])]
#[ORM\UniqueConstraint(name: 'UNIQ_EXERCISE_OWNER_NAME_EN', fields: ['owner', 'nameEn'])]
#[ORM\UniqueConstraint(name: 'UNIQ_EXERCISE_GLOBAL_NAME_FR', columns: ['global_name_fr'])]
#[ORM\UniqueConstraint(name: 'UNIQ_EXERCISE_GLOBAL_NAME_EN', columns: ['global_name_en'])]
#[UniqueEntity(fields: ['owner', 'nameFr'], message: 'exercise.name_taken', errorPath: 'nameFr', ignoreNull: 'nameFr')]
#[UniqueEntity(fields: ['owner', 'nameEn'], message: 'exercise.name_taken', errorPath: 'nameEn', ignoreNull: 'nameEn')]
class Exercise
{
    public const string CHECK_NAME = 'CHK_EXERCISE_NAME';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Null = global exercise (admin library). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?User $owner;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    #[Assert\Expression('value !== null or this.getNameEn() !== null', message: 'exercise.name_required')]
    private ?string $nameFr = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $nameEn = null;

    /** The French name while the exercise is global, else null: only carries UNIQ_EXERCISE_GLOBAL_NAME_FR. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $globalNameFr = null;

    /** The English name while the exercise is global, else null: only carries UNIQ_EXERCISE_GLOBAL_NAME_EN. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $globalNameEn = null;

    #[ORM\Column(length: 20, enumType: Muscle::class)]
    private Muscle $primaryMuscle;

    /** @var list<Muscle> */
    #[ORM\Column(type: Types::JSON, enumType: Muscle::class)]
    #[Assert\Expression('!(this.getPrimaryMuscle() in value)', message: 'exercise.secondary_contains_primary')]
    private array $secondaryMuscles = []; // @phpstan-ignore doctrine.columnType, doctrine.enumType (enum array in JSON: Doctrine maps it, phpstan-doctrine cannot type it)

    /** Default video; its ID is extracted when displaying (YouTubeVideo). */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[YouTubeUrl]
    private ?string $youtubeUrl = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $instructionsFr = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $instructionsEn = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(?User $owner, Muscle $primaryMuscle, ?\DateTimeImmutable $createdAt = null)
    {
        $this->owner = $owner;
        $this->primaryMuscle = $primaryMuscle;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    /**
     * A private copy of this exercise for $owner (names, muscles, video, instructions): what an athlete
     * keeps of their former coach's exercise when the coach deletes their account (AccountEraser).
     */
    public function copyFor(User $owner): self
    {
        $copy = new self($owner, $this->primaryMuscle);
        $copy->nameFr = $this->nameFr;
        $copy->nameEn = $this->nameEn;
        $copy->secondaryMuscles = $this->secondaryMuscles;
        $copy->youtubeUrl = $this->youtubeUrl;
        $copy->instructionsFr = $this->instructionsFr;
        $copy->instructionsEn = $this->instructionsEn;

        return $copy;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    /**
     * Files a new exercise in the global library (null) or in $owner's private one. The global names follow
     * (UNIQ_EXERCISE_GLOBAL_NAME_*).
     */
    public function setOwner(?User $owner): static
    {
        $this->owner = $owner;

        return $this->setNameFr($this->nameFr)->setNameEn($this->nameEn);
    }

    public function isGlobal(): bool
    {
        return !$this->owner instanceof User;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner === $user;
    }

    /**
     * The name in $locale, or in the other language when it is missing (§8).
     */
    public function getName(Locale $locale): string
    {
        return (string) (Locale::En === $locale ? ($this->nameEn ?? $this->nameFr) : ($this->nameFr ?? $this->nameEn));
    }

    /**
     * The name shown to a user: getName(), followed for a global exercise by its English name in
     * parentheses ("Développé couché (Bench Press)"), the one coaches know from their spreadsheets and
     * videos. Not repeated when it is already the name shown.
     */
    public function getDisplayName(Locale $locale): string
    {
        $name = $this->getName($locale);

        return $this->isGlobal() && null !== $this->nameEn && $this->nameEn !== $name
            ? \sprintf('%s (%s)', $name, $this->nameEn)
            : $name;
    }

    /**
     * The instructions in $locale, or in the other language when they are missing (§8).
     */
    public function getInstructions(Locale $locale): ?string
    {
        return Locale::En === $locale ? ($this->instructionsEn ?? $this->instructionsFr) : ($this->instructionsFr ?? $this->instructionsEn);
    }

    public function getNameFr(): ?string
    {
        return $this->nameFr;
    }

    public function setNameFr(?string $nameFr): static
    {
        $this->nameFr = BlankText::toNull($nameFr);
        $this->globalNameFr = $this->owner instanceof User ? null : $this->nameFr;

        return $this;
    }

    public function getNameEn(): ?string
    {
        return $this->nameEn;
    }

    public function setNameEn(?string $nameEn): static
    {
        $this->nameEn = BlankText::toNull($nameEn);
        $this->globalNameEn = $this->owner instanceof User ? null : $this->nameEn;

        return $this;
    }

    public function getPrimaryMuscle(): Muscle
    {
        return $this->primaryMuscle;
    }

    public function setPrimaryMuscle(Muscle $primaryMuscle): static
    {
        $this->primaryMuscle = $primaryMuscle;

        return $this;
    }

    /**
     * @return list<Muscle>
     */
    public function getSecondaryMuscles(): array
    {
        return $this->secondaryMuscles;
    }

    /**
     * @param iterable<Muscle> $secondaryMuscles
     */
    public function setSecondaryMuscles(iterable $secondaryMuscles): static
    {
        $muscles = [];
        foreach ($secondaryMuscles as $muscle) {
            $muscles[$muscle->value] = $muscle;
        }
        $this->secondaryMuscles = array_values($muscles);

        return $this;
    }

    public function getYoutubeUrl(): ?string
    {
        return $this->youtubeUrl;
    }

    public function setYoutubeUrl(?string $youtubeUrl): static
    {
        $this->youtubeUrl = BlankText::toNull($youtubeUrl);

        return $this;
    }

    /**
     * The default video, null when there is none (or the stored URL is no longer supported).
     */
    public function getVideo(): ?YouTubeVideo
    {
        return null === $this->youtubeUrl ? null : YouTubeVideo::tryFromUrl($this->youtubeUrl);
    }

    public function getInstructionsFr(): ?string
    {
        return $this->instructionsFr;
    }

    public function setInstructionsFr(?string $instructionsFr): static
    {
        $this->instructionsFr = BlankText::toNull($instructionsFr);

        return $this;
    }

    public function getInstructionsEn(): ?string
    {
        return $this->instructionsEn;
    }

    public function setInstructionsEn(?string $instructionsEn): static
    {
        $this->instructionsEn = BlankText::toNull($instructionsEn);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
