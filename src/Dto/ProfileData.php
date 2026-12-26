<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use App\Enum\Locale;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use App\Enum\WeightUnit;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Profile form data (§6.1, App\Form\ProfileType). A copy of the User rather than the entity itself:
 * an invalid submission must not change the logged-in user, which the session stores at the end of
 * the request (an invalid email there would log them out on the next one).
 */
#[UniqueEntity(fields: ['email'], message: 'profile.email.taken', entityClass: User::class, identifierFieldNames: ['id'])]
final class ProfileData
{
    public const array AVATAR_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** In bytes, 2 MB: said in the field's help and in the "too_large" message, checked first in the browser. */
    public const int AVATAR_MAX_SIZE = 2_000_000;

    /** Read by UniqueEntity: the user's own email is not a duplicate. */
    public ?int $id = null;

    #[Assert\NotBlank(message: 'user.first_name.required')]
    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'user.last_name.required')]
    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'user.email.required')]
    #[Assert\Email(message: 'user.email.invalid', mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    /** PHP's own limit (upload_max_filesize) gives the same message as the constraint's. */
    #[Assert\Image(
        maxSize: self::AVATAR_MAX_SIZE,
        mimeTypes: self::AVATAR_MIME_TYPES,
        maxSizeMessage: 'profile.avatar.too_large',
        mimeTypesMessage: 'profile.avatar.invalid_type',
        uploadIniSizeErrorMessage: 'profile.avatar.too_large',
    )]
    public ?UploadedFile $avatar = null;

    public bool $removeAvatar = false;

    /** Required, and must match, only when a new password is chosen. */
    #[Assert\When(
        expression: 'this.newPassword !== null',
        constraints: [new UserPassword(message: 'profile.password.current_invalid')],
    )]
    public ?string $currentPassword = null;

    #[Assert\Length(min: 8, max: 4096, minMessage: 'user.password.too_short')]
    public ?string $newPassword = null;

    #[Assert\NotNull]
    public ?Locale $locale = null;

    #[Assert\NotNull]
    public WeightUnit $weightUnit = WeightUnit::Kg;

    public bool $autoStartRest = false;

    /** The user's own choice, whatever their coach asks for. */
    public bool $rpeRequired = false;

    /** @var array<string, list<NotificationChannel>> NotificationEvent value => channels */
    public array $notifications = [];

    public static function fromUser(User $user, Locale $currentLocale): self
    {
        $data = new self();
        $data->id = $user->getId();
        $data->firstName = $user->getFirstName();
        $data->lastName = $user->getLastName();
        $data->email = $user->getEmail();
        // No profile language yet: the page shows the language currently in use.
        $data->locale = $user->getLocale() ?? $currentLocale;
        $data->weightUnit = $user->getWeightUnit();
        $data->autoStartRest = $user->isAutoStartRest();
        $data->rpeRequired = $user->isRpeRequired();
        foreach (NotificationEvent::cases() as $event) {
            $data->notifications[$event->value] = $user->getNotificationChannels($event);
        }

        return $data;
    }
}
