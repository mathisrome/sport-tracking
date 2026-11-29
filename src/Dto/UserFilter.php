<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Role;
use App\Enum\SortDirection;
use App\Enum\UserSort;
use App\Enum\UserStatus;
use App\Util\BlankText;

/**
 * Filters and order of the admin's user list (§6.4), from the props of App\Twig\Components\UserList.
 * A null role / status means "all".
 */
final readonly class UserFilter
{
    public function __construct(
        public ?string $q,
        public ?Role $role,
        public ?UserStatus $status,
        public UserSort $sort,
        public SortDirection $direction,
    ) {
    }

    /**
     * The trimmed search text, null when empty.
     */
    public function search(): ?string
    {
        return BlankText::toNull($this->q);
    }
}
