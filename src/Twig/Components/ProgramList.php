<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Controller\ProgramController;
use App\Dto\ProgramFilter;
use App\Dto\ProgramRow;
use App\Entity\User;
use App\Enum\ProgramSort;
use App\Enum\ProgramStatus;
use App\Enum\SortDirection;
use App\Service\ProgramEditor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The programs the user follows or wrote (App\Service\ProgramEditor::rows()), filtered as the search
 * and the status change and sorted by a click on a header (template: components/ProgramList.html.twig).
 * Filters and order are in the URL (?q=&status=&sort=&direction=), kept on reload.
 *
 * Its requests go to /_components: the rows are always the logged-in user's, each one checked by
 * ProgramVoter.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramList extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp(writable: true, url: true)]
    public string $q = '';

    /** Null (or an unknown value in the URL) = every status. */
    #[LiveProp(writable: true, url: true)]
    public ?ProgramStatus $status = null;

    #[LiveProp(url: true)]
    public ProgramSort $sort = ProgramSort::StartDate;

    #[LiveProp(url: true)]
    public SortDirection $direction = SortDirection::Desc;

    public function __construct(
        private readonly ProgramEditor $editor,
    ) {
    }

    #[LiveAction]
    public function sort(#[LiveArg] ProgramSort $column): void
    {
        $this->direction = SortDirection::afterClick($this->sort, $this->direction, $column);
        $this->sort = $column;
    }

    /**
     * @return list<ProgramRow>
     */
    public function getRows(): array
    {
        $user = $this->getUser();
        \assert($user instanceof User);

        return $this->editor->rows($user, $this->filter());
    }

    public function isFiltered(): bool
    {
        return $this->filter()->isFiltered();
    }

    private function filter(): ProgramFilter
    {
        return new ProgramFilter($this->q, $this->status, $this->sort, $this->direction);
    }

    /**
     * @return list<ProgramStatus>
     */
    public function getStatuses(): array
    {
        return ProgramStatus::cases();
    }

    public function getArchiveTokenId(): string
    {
        return ProgramController::ARCHIVE_TOKEN_ID;
    }

    public function getDuplicateTokenId(): string
    {
        return ProgramController::DUPLICATE_TOKEN_ID;
    }
}
