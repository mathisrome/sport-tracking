<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ProgramFilter;
use App\Entity\CoachAthlete;
use App\Entity\Exercise;
use App\Entity\Prescription;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\ProgramWeek;
use App\Entity\PushSubscription;
use App\Entity\RestTimer;
use App\Entity\SessionExercise;
use App\Entity\SetDrop;
use App\Entity\SetLog;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Enum\NotificationEvent;
use App\Enum\SetType;
use App\Enum\WellnessCriterion;
use App\Repository\CoachAthleteRepository;
use App\Repository\ExerciseRepository;
use App\Repository\ProgramRepository;
use App\Repository\PushSubscriptionRepository;
use App\Repository\RestTimerRepository;
use App\Repository\WellnessCheckInRepository;
use App\Repository\WorkoutSessionRepository;
use App\ValueObject\Tempo;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * The user's personal data as one JSON document (GDPR right of access and portability), downloaded
 * from their profile.
 *
 * One top-level section per kind of data, each built by its own method from the user's point of view:
 * a new kind of data (body weight, photos…) is one more section, and FORMAT_VERSION goes
 * up when an existing section changes shape. Dates are ISO 8601, enums their stored value; free text
 * (notes, names) is exported as typed. Secrets (password hash, invitation tokens, password reset links, the address and keys of a device) are left out.
 */
final readonly class PersonalDataExporter
{
    public const int FORMAT_VERSION = 8;

    public function __construct(
        private SerializerInterface $serializer,
        private ProgramRepository $programRepository,
        private WorkoutSessionRepository $workoutSessionRepository,
        private WellnessCheckInRepository $wellnessCheckInRepository,
        private RestTimerRepository $restTimerRepository,
        private PushSubscriptionRepository $pushSubscriptionRepository,
        private CoachAthleteRepository $coachAthleteRepository,
        private ExerciseRepository $exerciseRepository,
        private AvatarStorage $avatarStorage,
    ) {
    }

    public function export(User $user, \DateTimeImmutable $now = new \DateTimeImmutable()): string
    {
        return $this->serializer->serialize($this->data($user, $now), JsonEncoder::FORMAT, [
            JsonEncode::OPTIONS => \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION,
            DateTimeNormalizer::FORMAT_KEY => \DateTimeInterface::ATOM,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function data(User $user, \DateTimeImmutable $now = new \DateTimeImmutable()): array
    {
        return [
            'formatVersion' => self::FORMAT_VERSION,
            'exportedAt' => $now,
            'profile' => $this->profile($user),
            'coaching' => $this->coaching($user),
            'privateExercises' => array_map($this->exercise(...), $this->exerciseRepository->findBy(['owner' => $user], ['id' => 'ASC'])),
            'programs' => array_map(fn (Program $program): array => $this->program($program, $user), $this->programRepository->findForUser($user, new ProgramFilter())),
            'workoutSessions' => array_map($this->session(...), $this->workoutSessionRepository->findForAthlete($user)),
            'wellnessCheckIns' => array_map($this->wellnessCheckIn(...), $this->wellnessCheckInRepository->findForAthlete($user)),
            'restTimers' => array_map($this->restTimer(...), $this->restTimerRepository->findForAthlete($user)),
            'notificationDevices' => array_map($this->notificationDevice(...), $this->pushSubscriptionRepository->findForUser($user)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(User $user): array
    {
        $notifications = [];
        foreach (NotificationEvent::cases() as $event) {
            $notifications[$event->value] = $user->getNotificationChannels($event);
        }

        return [
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'role' => $user->getRole(),
            'locale' => $user->getLocale(),
            'weightUnit' => $user->getWeightUnit(),
            'autoStartRest' => $user->isAutoStartRest(),
            'rpeRequired' => $user->isRpeRequired(),
            'notifications' => $notifications,
            'healthDataConsent' => [
                'given' => $user->hasHealthDataConsent(),
                'answeredAt' => $user->getHealthDataConsentAnsweredAt(),
            ],
            'avatar' => $this->avatarStorage->url($user),
            'lastActiveAt' => $user->getLastActiveAt(),
        ];
    }

    /**
     * The user's coaching links, as coach (their athletes and invitations) or as athlete (their coaches).
     *
     * @return list<array<string, mixed>>
     */
    private function coaching(User $user): array
    {
        $links = [
            ...$this->coachAthleteRepository->findBy(['coach' => $user], ['invitedAt' => 'ASC']),
            ...$this->coachAthleteRepository->findBy(['athlete' => $user], ['invitedAt' => 'ASC']),
        ];

        return array_map(static fn (CoachAthlete $link): array => [
            'role' => $link->getCoach() === $user ? 'coach' : 'athlete',
            'coach' => $link->getCoach()->getDisplayName(),
            'athlete' => $link->getAthlete()?->getDisplayName(),
            'invitedEmail' => $link->getInvitedEmail(),
            'status' => $link->getStatus(),
            'invitedAt' => $link->getInvitedAt(),
            'acceptedAt' => $link->getAcceptedAt(),
            'endedAt' => $link->getEndedAt(),
            'rpeRequired' => $link->isRpeRequired(),
        ], $links);
    }

    /**
     * @return array<string, mixed>
     */
    private function exercise(Exercise $exercise): array
    {
        return [
            'nameFr' => $exercise->getNameFr(),
            'nameEn' => $exercise->getNameEn(),
            'primaryMuscle' => $exercise->getPrimaryMuscle(),
            'secondaryMuscles' => $exercise->getSecondaryMuscles(),
            'youtubeUrl' => $exercise->getYoutubeUrl(),
            'instructionsFr' => $exercise->getInstructionsFr(),
            'instructionsEn' => $exercise->getInstructionsEn(),
            'createdAt' => $exercise->getCreatedAt(),
        ];
    }

    /**
     * A program the user follows or wrote, with its weeks, days and prescribed exercises: all its weeks
     * for its author, only the published ones for its athlete (as ProgramController::show()).
     *
     * @return array<string, mixed>
     */
    private function program(Program $program, User $user): array
    {
        return [
            'name' => $program->getName(),
            'goal' => $program->getGoal(),
            'status' => $program->getStatus(),
            'startDate' => $program->getStartDate()->format('Y-m-d'),
            'plannedWeeks' => $program->getPlannedWeeks(),
            'athlete' => $program->getAthlete() === $user ? null : $program->getAthlete()->getDisplayName(),
            'author' => $program->isAuthoredBy($user) ? null : $program->getAuthor()?->getDisplayName(),
            'writtenByMe' => $program->isAuthoredBy($user),
            'createdAt' => $program->getCreatedAt(),
            'updatedAt' => $program->getUpdatedAt(),
            'weeks' => array_map(fn (ProgramWeek $week): array => [
                'number' => $week->getNumber(),
                'publishedAt' => $week->getPublishedAt(),
                'days' => array_map(fn (ProgramDay $day): array => [
                    'position' => $day->getPosition(),
                    'name' => $day->getName(),
                    'suggestedWeekday' => $day->getSuggestedWeekday(),
                    'exercises' => array_map(fn (ProgramExercise $line): array => [
                        'letter' => $line->getLetter(),
                        'exercise' => $this->exerciseName($line->getExercise()),
                        'prescription' => $this->prescription($line->getPrescription()),
                    ], $day->getOrderedExercises()),
                ], $week->getOrderedDays()),
            ], $program->isAuthoredBy($user) ? $program->getWeeks()->getValues() : $program->getPublishedWeeks()),
        ];
    }

    /**
     * A session the user played, with the prescription copied at launch and the sets logged.
     *
     * @return array<string, mixed>
     */
    private function session(WorkoutSession $session): array
    {
        return [
            'program' => $session->getProgram()->getName(),
            'day' => $session->getProgramDay()->getName(),
            'programWeekNumber' => $session->getProgramWeekNumber(),
            'status' => $session->getStatus(),
            'startedAt' => $session->getStartedAt(),
            'finishedAt' => $session->getFinishedAt(),
            'correctedAt' => $session->getCorrectedAt(),
            'sessionRpe' => $session->getSessionRpe(),
            'durationMinutes' => $session->getDurationMinutes(),
            'athleteNote' => $session->getAthleteNote(),
            'coachComment' => $session->getCoachComment(),
            'coachCommentedAt' => $session->getCoachCommentedAt(),
            'exercises' => array_map(fn (SessionExercise $line): array => [
                'letter' => $line->getLetter(),
                'exercise' => $this->exerciseName($line->getExercise()),
                'skipped' => $line->isSkipped(),
                'athleteNote' => $line->getAthleteNote(),
                'prescription' => $this->prescription($line->getPrescription()),
                'sets' => array_map(static fn (SetLog $set): array => [
                    'type' => $set->getType(),
                    'number' => $set->getSetNumber(),
                    'reps' => $set->getReps(),
                    'load' => $set->getLoad()?->value,
                    'loadUnit' => $set->getLoad()?->unit,
                    'loadLabel' => $set->getLoadLabel(),
                    'rpe' => $set->getRpe(),
                    'durationSeconds' => $set->getDurationSeconds(),
                    'loggedAt' => $set->getLoggedAt(),
                    'drops' => array_map(static fn (SetDrop $drop): array => [
                        'reps' => $drop->getReps(),
                        'load' => $drop->getLoad()?->value,
                        'loadUnit' => $drop->getLoad()?->unit,
                        'loadLabel' => $drop->getLoadLabel(),
                        'rpe' => $drop->getRpe(),
                    ], $set->getDrops()),
                ], array_merge(...array_map($line->getSetLogs(...), SetType::cases()))),
            ], $session->getExercises()),
        ];
    }

    /**
     * How the user felt before a session, matched to it by its start: each rating from 1 to 5.
     *
     * @return array<string, mixed>
     */
    private function wellnessCheckIn(WellnessCheckIn $checkIn): array
    {
        $ratings = [];
        foreach (WellnessCriterion::cases() as $criterion) {
            $ratings[$criterion->value] = $checkIn->getRating($criterion);
        }

        return [
            'day' => $checkIn->getSession()->getProgramDay()->getName(),
            'sessionStartedAt' => $checkIn->getSession()->getStartedAt(),
            ...$ratings,
            'note' => $checkIn->getNote(),
        ];
    }

    /**
     * A rest the user took between two sets, matched to its session by its start.
     *
     * @return array<string, mixed>
     */
    private function restTimer(RestTimer $timer): array
    {
        return [
            'day' => $timer->getSession()->getProgramDay()->getName(),
            'sessionStartedAt' => $timer->getSession()->getStartedAt(),
            'startedAt' => $timer->getStartedAt(),
            'endsAt' => $timer->getEndsAt(),
            'status' => $timer->getStatus(),
        ];
    }

    /**
     * A device that receives the user's notifications.
     *
     * @return array<string, mixed>
     */
    private function notificationDevice(PushSubscription $device): array
    {
        return ['browser' => $device->getUserAgent(), 'registeredAt' => $device->getRegisteredAt()];
    }

    /**
     * @return array{fr: ?string, en: ?string}
     */
    private function exerciseName(Exercise $exercise): array
    {
        return ['fr' => $exercise->getNameFr(), 'en' => $exercise->getNameEn()];
    }

    /**
     * @return array<string, mixed>
     */
    private function prescription(Prescription $prescription): array
    {
        $tempo = $prescription->getTempo();

        return [
            'targetMuscle' => $prescription->getTargetMuscle(),
            'technique' => $prescription->getTechnique(),
            'groupKey' => $prescription->getGroupKey(),
            'warmup' => $prescription->getWarmup(),
            'sets' => $prescription->getSets(),
            'repsMin' => $prescription->getRepsMin(),
            'repsMax' => $prescription->getRepsMax(),
            'amrap' => $prescription->isAmrap(),
            'timed' => $prescription->isTimed(),
            'tempo' => $tempo instanceof Tempo ? (string) $tempo : null,
            'restSeconds' => $prescription->getRestSeconds(),
            'percentRm' => $prescription->getPercentRm(),
            'targetRpe' => $prescription->getTargetRpe(),
            'coachNotes' => $prescription->getCoachNotes(),
        ];
    }
}
