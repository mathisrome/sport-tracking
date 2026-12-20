<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Controller\ExerciseController;
use App\Dto\ExerciseFilter;
use App\Dto\ExerciseRow;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\ExerciseSort;
use App\Enum\Muscle;
use App\Enum\SortDirection;
use App\Security\Voter\ExerciseVoter;
use App\Service\ExerciseLibrary;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * C5 · The exercise library table of App\Service\ExerciseLibrary, filtered as the search and the
 * selects change and sorted by a click on a header (template: components/ExerciseList.html.twig).
 * Filters and order are in the URL (?q=&muscle=&scope=&sort=&direction=), kept on reload.
 *
 * Its requests go to /_components: the right to manage a library is checked here again, and the
 * library is always the logged-in user's.
 */
#[AsLiveComponent]
#[IsGranted(ExerciseVoter::CREATE)]
final class ExerciseList extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp(writable: true, url: true)]
    public string $q = '';

    /** Null (or an unknown value in the URL) = every muscle. */
    #[LiveProp(writable: true, url: true)]
    public ?Muscle $muscle = null;

    /** Null = global and private exercises; ignored in the global library alone (admin). */
    #[LiveProp(writable: true, url: true)]
    public ?ExerciseScope $scope = null;

    #[LiveProp(url: true)]
    public ExerciseSort $sort = ExerciseSort::Name;

    #[LiveProp(url: true)]
    public SortDirection $direction = SortDirection::Asc;

    public function __construct(
        private readonly ExerciseLibrary $library,
    ) {
    }

    #[LiveAction]
    public function sort(#[LiveArg] ExerciseSort $column): void
    {
        $this->direction = SortDirection::afterClick($this->sort, $this->direction, $column);
        $this->sort = $column;
    }

    /**
     * @return list<ExerciseRow>
     */
    public function getRows(): array
    {
        return $this->library->rows($this->owner(), $this->filter());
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

    /** The global library alone (admin): no global / private filter or column. */
    public function isShowScope(): bool
    {
        return $this->owner() instanceof User;
    }

    /**
     * @return list<Muscle>
     */
    public function getMuscles(): array
    {
        return Muscle::cases();
    }

    /**
     * @return list<ExerciseScope>
     */
    public function getScopes(): array
    {
        return ExerciseScope::cases();
    }

    public function getDeleteTokenId(): string
    {
        return ExerciseController::DELETE_TOKEN_ID;
    }

    private function filter(): ExerciseFilter
    {
        return new ExerciseFilter($this->q, $this->muscle, $this->scope, $this->sort, $this->direction);
    }

    private function owner(): ?User
    {
        $user = $this->getUser();
        \assert($user instanceof User);

        return $this->library->owner($user);
    }
}
