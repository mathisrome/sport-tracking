<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Role;
use App\Enum\SortDirection;
use App\Enum\UserSort;
use App\Enum\UserStatus;
use App\Util\BlankText;
use App\Util\ListQuery;

/**
 * Filters and order of the admin's user list (§6.4), from the props of App\Twig\Components\UserList.
 * A null role / status means "all".
 */
final readonly class UserFilter
{
    public function __construct(
        public ?string $q = null,
        public ?Role $role = null,
        public ?UserStatus $status = null,
        public UserSort $sort = UserSort::Email,
        public SortDirection $direction = SortDirection::Asc,
    ) {
    }

    /**
     * The trimmed search text, null when empty.
     */
    public function search(): ?string
    {
        return BlankText::toNull($this->q);
    }

    /**
     * The filters and order as the list's URL query (App\Util\ListQuery), for the forms and actions opened
     * from the list. Read back by App\ValueResolver\ListQueryValueResolver.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        $default = new self();

        return ListQuery::of(['q' => $this->search(), 'role' => $this->role?->value, 'status' => $this->status?->value], $this->sort, $this->direction, $default->sort, $default->direction);
    }
}
