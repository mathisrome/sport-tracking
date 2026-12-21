<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Controller\Coaching\AthleteController;
use App\Dto\AthleteFilter;
use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\AthleteSort;
use App\Enum\SortDirection;
use App\Repository\CoachAthleteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * C6 · The coach's athletes, searched as the text changes and sorted by a click on a header
 * (template: components/AthleteList.html.twig). Search and order are in the URL
 * (?q=&sort=&direction=), kept on reload.
 *
 * Its requests go to /_components: the coach role is checked here again, and the links are always
 * the logged-in coach's.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_COACH)]
final class AthleteList extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp(writable: true, url: true)]
    public string $q = '';

    #[LiveProp(url: true)]
    public AthleteSort $sort = AthleteSort::Name;

    #[LiveProp(url: true)]
    public SortDirection $direction = SortDirection::Asc;

    public function __construct(
        private readonly CoachAthleteRepository $coachAthleteRepository,
    ) {
    }

    #[LiveAction]
    public function sort(#[LiveArg] AthleteSort $column): void
    {
        $this->direction = SortDirection::afterClick($this->sort, $this->direction, $column);
        $this->sort = $column;
    }

    /**
     * @return list<CoachAthlete>
     */
    public function getLinks(): array
    {
        $coach = $this->getUser();
        \assert($coach instanceof User);

        return $this->coachAthleteRepository->findActiveForCoach($coach, $this->filter());
    }

    public function isFiltered(): bool
    {
        return $this->filter()->isFiltered();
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

    private function filter(): AthleteFilter
    {
        return new AthleteFilter($this->q, $this->sort, $this->direction);
    }

    public function getEndTokenId(): string
    {
        return AthleteController::END_TOKEN_ID;
    }
}
