<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Role;
use App\Enum\UserStatus;

/**
 * One line of the admin's user list (§6.4).
 */
final readonly class UserRow
{
    /**
     * @param bool $statusEditable the viewer may deactivate / reactivate it (App\Security\Voter\UserVoter)
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public Role $role,
        public UserStatus $status,
        public bool $statusEditable,
    ) {
    }

    public function isActive(): bool
    {
        return UserStatus::Active === $this->status;
    }
}
