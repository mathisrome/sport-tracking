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
use App\Security\Voter\AthleteVoter;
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
 * On an athlete's page (C2), $athlete narrows it to the programs that athlete follows, whoever wrote
 * them; the Athlete column is then left out.
 *
 * Its requests go to /_components: the rows are always the logged-in user's, each one checked by
 * ProgramVoter, and $athlete (not writable: its checksum stops a client from swapping it) is checked
 * again by AthleteVoter on each render.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramList extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp(writable: true, url: true)]
    public string $q = '';

    /** Null = the programs the user follows or wrote; an athlete = the ones that athlete follows. */
    #[LiveProp]
    public ?User $athlete = null;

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
        if ($this->athlete instanceof User) {
            $this->denyAccessUnlessGranted(AthleteVoter::VIEW, $this->athlete);
        }

        return $this->editor->rows($user, $this->filter(), $this->athlete);
    }

    /** On an athlete's page every row is theirs: no Athlete column. */
    public function isForAthlete(): bool
    {
        return $this->athlete instanceof User;
    }

    public function isFiltered(): bool
    {
        return $this->filter()->isFiltered();
    }

    /**
     * The filters and order as a URL query, for the archive action: it comes back to the list as it was.
     * Empty on an athlete's page, whose archive goes to the program list as before (its filters are not
     * that list's).
     *
     * @return array<string, string>
     */
    public function getListQuery(): array
    {
        return $this->athlete instanceof User ? [] : $this->filter()->toQuery();
    }

    /**
     * What a row's links carry for the program's page to lead back here (ProgramController::back()): the
     * athlete, or the filters and order.
     *
     * @return array<string, int|string>
     */
    public function getRowQuery(): array
    {
        return $this->athlete instanceof User ? ['athlete' => (int) $this->athlete->getId()] : $this->getListQuery();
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
