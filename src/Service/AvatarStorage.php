<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Profile photos (§6.1): files with a random name under public/uploads/avatars, served as they are.
 * User::$avatarPath holds the file name only.
 */
final readonly class AvatarStorage
{
    private const string PUBLIC_PATH = 'uploads/avatars';

    public function __construct(
        #[Autowire(param: 'app.avatar_directory')]
        private string $directory,
        private Packages $packages,
        private Filesystem $filesystem = new Filesystem(),
    ) {
    }

    /**
     * Stores $file as the user's photo, replacing the previous one.
     */
    public function replace(User $user, UploadedFile $file): void
    {
        $fileName = bin2hex(random_bytes(16)).'.'.($file->guessExtension() ?? 'bin');
        $file->move($this->directory, $fileName);

        $this->remove($user);
        $user->setAvatarPath($fileName);
    }

    public function remove(User $user): void
    {
        $fileName = $user->getAvatarPath();
        if (null !== $fileName) {
            $this->filesystem->remove($this->directory.'/'.basename($fileName));
            $user->setAvatarPath(null);
        }
    }

    /**
     * Public URL of the user's photo, null without one (also {{ avatar_url(user) }}, App\Twig\Extension\AvatarExtension).
     */
    public function url(User $user): ?string
    {
        $fileName = $user->getAvatarPath();

        return null === $fileName ? null : $this->packages->getUrl(self::PUBLIC_PATH.'/'.$fileName);
    }
}
