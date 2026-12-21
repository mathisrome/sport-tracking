<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Controller\Admin\UserController;
use App\Dto\UserFilter;
use App\Dto\UserRow;
use App\Entity\User;
use App\Enum\Role;
use App\Enum\SortDirection;
use App\Enum\UserSort;
use App\Enum\UserStatus;
use App\Service\UserAdministration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * §6.4 · The admin's user table of App\Service\UserAdministration, filtered as the search and the
 * selects change and sorted by a click on a header (template: components/UserList.html.twig).
 * Filters and order are in the URL (?q=&role=&status=&sort=&direction=), kept on reload.
 *
 * Its requests go to /_components: the admin role is checked here again.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ADMIN)]
final class UserList extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp(writable: true, url: true)]
    public string $q = '';

    /** Null (or an unknown value in the URL) = every role. */
    #[LiveProp(writable: true, url: true)]
    public ?Role $role = null;

    /** Null = active and inactive accounts. */
    #[LiveProp(writable: true, url: true)]
    public ?UserStatus $status = null;

    #[LiveProp(url: true)]
    public UserSort $sort = UserSort::Email;

    #[LiveProp(url: true)]
    public SortDirection $direction = SortDirection::Asc;

    public function __construct(
        private readonly UserAdministration $administration,
    ) {
    }

    #[LiveAction]
    public function sort(#[LiveArg] UserSort $column): void
    {
        $this->direction = SortDirection::afterClick($this->sort, $this->direction, $column);
        $this->sort = $column;
    }

    /**
     * @return list<UserRow>
     */
    public function getRows(): array
    {
        return $this->administration->rows($this->filter());
    }

    /**
     * The filters and order as a URL query, for the row actions and the forms opened from the list: they
     * come back to it as it was (the page's other links read it from data-list-query, list_query_controller.js).
     *
     * @return array<string, string>
     */
    public function getListQuery(): array
    {
        return $this->filter()->toQuery();
    }

    /**
     * @return list<Role>
     */
    public function getRoles(): array
    {
        return Role::cases();
    }

    /**
     * @return list<UserStatus>
     */
    public function getStatuses(): array
    {
        return UserStatus::cases();
    }

    private function filter(): UserFilter
    {
        return new UserFilter($this->q, $this->role, $this->status, $this->sort, $this->direction);
    }

    public function getStatusTokenId(): string
    {
        return UserController::STATUS_TOKEN_ID;
    }
}
