<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Role;
use App\Enum\UserStatus;
use App\Util\BlankText;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Filters of the admin's user list (§6.4), bound from the query string. An empty or unknown role /
 * status means "all" (the "all" option of a GET form submits an empty value).
 */
final readonly class UserFilter
{
    public function __construct(
        #[Assert\Length(max: 180)]
        public ?string $q = null,
        public ?Role $role = null,
        public ?UserStatus $status = null,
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
