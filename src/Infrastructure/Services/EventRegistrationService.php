<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Modules\EventRegistrations\Application\DTOs\BulkTransitionResultDTO;
use Modules\EventRegistrations\Application\DTOs\EventRegistrationResponseDTO;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\DTOs\UpdateRegistrationConfigDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\MembershipCheckerInterface;
use Modules\EventRegistrations\Application\Services\PublishedEventCheckerInterface;
use Modules\EventRegistrations\Application\Services\RegistrationAccountInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Domain\Enums\ConfirmationSource;
use Modules\EventRegistrations\Domain\Enums\PromotionTrigger;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Events\RegistrationConfirmed;
use Modules\EventRegistrations\Domain\Events\RegistrationRejected;
use Modules\EventRegistrations\Domain\Events\UserRegisteredToEvent;
use Modules\EventRegistrations\Domain\Events\UserUnregisteredFromEvent;
use Modules\EventRegistrations\Domain\Exceptions\AlreadyRegisteredException;
use Modules\EventRegistrations\Domain\Exceptions\CannotCancelRegistrationException;
use Modules\EventRegistrations\Domain\Exceptions\EventFullException;
use Modules\EventRegistrations\Domain\Exceptions\InvalidAnswersException;
use Modules\EventRegistrations\Domain\Exceptions\InvalidRegistrationTransitionException;
use Modules\EventRegistrations\Domain\Exceptions\MembersOnlyException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationClosedException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationNotFoundException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationRejectedException;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\Services\Clock;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Infrastructure\Analytics\RegistrationUsage;

final readonly class EventRegistrationService implements EventRegistrationServiceInterface
{
    use EnsuresPublishedEvent;

    public function __construct(
        private EventRegistrationRepositoryInterface $registrationRepository,
        private EventRegistrationConfigRepositoryInterface $configRepository,
        private WaitingListServiceInterface $waitingListService,
        private MembershipCheckerInterface $membershipChecker,
        private PublishedEventCheckerInterface $publishedEvents,
        private Clock $clock,
        private RegistrationUsage $usage,
        private RegistrationAccountInterface $accounts,
    ) {}

    public function meetsMembersOnly(string $eventId, ?string $userId): bool
    {
        return $this->meetsMembersOnlyRequirement($this->configRepository->findByEventOrDefault($eventId), $userId);
    }

    public function register(RegisterToEventDTO $dto): EventRegistrationResponseDTO
    {
        $this->ensurePublished($dto->eventId);

        return DB::transaction(function () use ($dto): EventRegistrationResponseDTO {
            // The account first, as an erasure takes it: see RegistrationAccountInterface
            $this->accounts->hold($dto->userId);
            $this->registrationRepository->lockEvents([$dto->eventId]);

            return $this->signUp($dto);
        });
    }

    private function signUp(RegisterToEventDTO $dto): EventRegistrationResponseDTO
    {
        // Check if user is already registered
        $existing = $this->registrationRepository->findByUserAndEvent($dto->userId, $dto->eventId);
        if ($existing instanceof EventRegistration && ! $existing->state()->isFinal()) {
            throw AlreadyRegisteredException::userAlreadyRegistered($dto->eventId, $dto->userId);
        }

        // A cancelled registration may register again; a rejected one stays as the organisers left it
        if ($existing instanceof EventRegistration && $existing->state() === RegistrationState::Rejected) {
            throw RegistrationRejectedException::cannotRegisterAgain($dto->eventId, $dto->userId);
        }

        // Get config and validate registration is open
        $config = $this->configRepository->findByEventOrDefault($dto->eventId);
        $now = $this->clock->now();

        if (! $config->isOpen($now)) {
            // The start of the event closes registration whatever the configured dates say
            if ($config->hasEventStarted($now)) {
                throw RegistrationClosedException::eventStarted($dto->eventId);
            }
            if (! $config->isRegistrationEnabled()) {
                throw RegistrationClosedException::disabled($dto->eventId);
            }
            if ($config->registrationOpensAt() instanceof \DateTimeImmutable && $now < $config->registrationOpensAt()) {
                throw RegistrationClosedException::notYetOpen($dto->eventId);
            }
            throw RegistrationClosedException::alreadyClosed($dto->eventId);
        }

        // Members-only events, checked before the waiting list is considered
        if (! $this->meetsMembersOnlyRequirement($config, $dto->userId)) {
            throw MembersOnlyException::membersOnly($dto->eventId);
        }

        // Check capacity
        $currentConfirmed = $this->registrationRepository->countConfirmedByEvent($dto->eventId);

        // Determine initial state
        $state = $this->determineInitialState($config, $currentConfirmed);

        if (! $state instanceof RegistrationState) {
            // Both main list and waiting list are full
            throw EventFullException::noSpotsAvailable($dto->eventId);
        }

        if ($state === RegistrationState::WaitingList) {
            // Check waiting list capacity
            $currentWaiting = $this->registrationRepository->countWaitingListByEvent($dto->eventId);
            if ($config->hasWaitingListLimit() && $currentWaiting >= $config->maxWaitingList()) {
                throw EventFullException::waitingListFull($dto->eventId);
            }
        }

        // Last of all: whoever cannot sign up anyway is told why, not asked to correct the form
        $problems = $config->answerProblems($dto->formData);

        if ($problems !== []) {
            throw InvalidAnswersException::forEvent($dto->eventId, $problems);
        }

        if ($state === RegistrationState::WaitingList) {
            return $this->waitingListService->addToWaitingList(
                $dto->eventId,
                $dto->userId,
                $dto->formData,
                $existing, // Pass existing registration to reactivate if cancelled
                $config,
                $dto->notes,
            );
        }

        // Reactivate an existing cancelled registration or create a new one
        if ($existing instanceof EventRegistration && $existing->state()->isFinal()) {
            $registration = $existing;
            $registration->reactivate($state, $dto->formData, $dto->notes, $config->askedQuestions());
        } else {
            $registration = new EventRegistration(
                id: EventRegistrationId::generate(),
                eventId: $dto->eventId,
                userId: $dto->userId,
                state: $state,
                formData: $dto->formData,
                notes: $dto->notes,
                formQuestions: $config->askedQuestions(),
            );
        }

        // If auto-confirm (no manual confirmation required)
        if (! $config->requiresConfirmation() && $registration->state() === RegistrationState::Pending) {
            $registration->confirm();
        }

        $this->registrationRepository->save($registration);

        $registered = UserRegisteredToEvent::create(
            registrationId: $registration->id()->value,
            eventId: $registration->eventId(),
            userId: $registration->userId(),
            state: $registration->state(),
        );
        // Announced once committed: a queued listener must find the registration
        DB::afterCommit(static fn () => Event::dispatch($registered));

        // If confirmed, dispatch confirmation event
        if ($registration->state() === RegistrationState::Confirmed) {
            $confirmed = RegistrationConfirmed::create(
                registrationId: $registration->id()->value,
                eventId: $registration->eventId(),
                userId: $registration->userId(),
                source: ConfirmationSource::Registration,
            );
            DB::afterCommit(static fn () => Event::dispatch($confirmed));
            $this->usage->confirmed($config, ConfirmationSource::Registration);
        } elseif ($registration->state() === RegistrationState::Pending) {
            // Waiting for the staff: counted when it is asked for, never when the staff answers
            $this->usage->requested($config);
        }

        return EventRegistrationResponseDTO::fromEntity($registration);
    }

    public function cancel(string $eventId, string $userId): void
    {
        $this->ensurePublished($eventId);

        // The spot is handed out by whoever hears about it, once this is committed: moving somebody
        // up takes their account, which never goes after the event
        [$registration, $previousState] = DB::transaction(fn (): array => $this->cancelHeld($eventId, $userId));

        // Dispatch domain event
        Event::dispatch(UserUnregisteredFromEvent::create(
            registrationId: $registration->id()->value,
            eventId: $registration->eventId(),
            userId: $registration->userId(),
            previousState: $previousState,
        ));

        $this->usage->cancelled($previousState);
    }

    /**
     * @return array{EventRegistration, RegistrationState} the registration, and the state it had
     */
    private function cancelHeld(string $eventId, string $userId): array
    {
        $found = $this->registrationRepository->findByUserAndEvent($userId, $eventId);

        if (! $found instanceof EventRegistration) {
            throw RegistrationNotFoundException::forUserAndEvent($userId, $eventId);
        }

        $registration = $this->hold($found->id()->value);

        // Check if cancellation deadline has passed
        $config = $this->configRepository->findByEventOrDefault($eventId);
        $now = $this->clock->now();

        // Users cannot leave once the event has started, whatever the deadline says
        if ($config->hasEventStarted($now)) {
            throw CannotCancelRegistrationException::eventStarted($eventId);
        }

        if (! $config->canCancelNow($now)) {
            throw CannotCancelRegistrationException::deadlinePassed($eventId);
        }

        $previousState = $registration->state();
        $registration->cancel();

        $this->registrationRepository->save($registration);

        return [$registration, $previousState];
    }

    /**
     * The registration, read again once its event and its own row are held: whatever was counted or
     * decided before could be from before somebody else's change. Every change of an event takes them
     * in this order (event-registrations#174): the account, when it is needed, the event and the
     * registration. Call it inside a transaction.
     */
    private function hold(string $registrationId): EventRegistration
    {
        $id = EventRegistrationId::fromString($registrationId);
        $this->registrationRepository->lockEvents([$this->registrationRepository->findOrFail($id)->eventId()]);

        return $this->registrationRepository->lock($id) ?? throw RegistrationNotFoundException::withId($id->value);
    }

    /**
     * Several at once, like hold().
     *
     * @param  array<string>  $registrationIds
     * @return list<EventRegistration>
     */
    private function holdMany(array $registrationIds): array
    {
        $eventIds = array_map(
            fn (string $registrationId): string => $this->registrationRepository->findOrFail(EventRegistrationId::fromString($registrationId))->eventId(),
            $registrationIds,
        );
        $this->registrationRepository->lockEvents(array_values(array_unique($eventIds)));

        sort($registrationIds);

        return array_map(
            fn (string $registrationId): EventRegistration => $this->registrationRepository->lock(EventRegistrationId::fromString($registrationId))
                ?? throw RegistrationNotFoundException::withId($registrationId),
            $registrationIds,
        );
    }

    public function confirm(string $registrationId): EventRegistrationResponseDTO
    {
        return DB::transaction(fn (): EventRegistrationResponseDTO => $this->confirmHeld($this->hold($registrationId)));
    }

    private function confirmHeld(EventRegistration $registration): EventRegistrationResponseDTO
    {
        // The state first: a cancelled registration says so, not that the event is full
        if (! $registration->state()->canBeConfirmed()) {
            throw InvalidRegistrationTransitionException::cannotConfirm($registration->id()->value, $registration->state());
        }

        if ($this->freeSpots($registration->eventId()) === 0) {
            throw EventFullException::noSpotsToConfirm($registration->eventId());
        }

        $wasWaiting = $registration->isOnWaitingList();
        $registration->confirm();
        $this->registrationRepository->save($registration);

        // Whoever was behind on the waiting list moves up
        if ($wasWaiting) {
            $this->waitingListService->recalculatePositions($registration->eventId());
        }

        $this->announceConfirmation($registration);

        return EventRegistrationResponseDTO::fromEntity($registration);
    }

    public function confirmMany(array $registrationIds): BulkTransitionResultDTO
    {
        return DB::transaction(fn (): BulkTransitionResultDTO => $this->confirmAllHeld($this->holdMany($registrationIds)));
    }

    /**
     * @param  list<EventRegistration>  $registrations
     */
    private function confirmAllHeld(array $registrations): BulkTransitionResultDTO
    {
        $confirmable = array_values(array_filter(
            $registrations,
            fn (EventRegistration $registration): bool => $registration->state()->canBeConfirmed(),
        ));
        $skippedInvalid = count($registrations) - count($confirmable);

        // The waiting list first, by position; then pending registrations, oldest first
        usort($confirmable, fn (EventRegistration $a, EventRegistration $b): int => $this->confirmationOrder($a) <=> $this->confirmationOrder($b));

        $confirmed = 0;
        $skippedFull = 0;

        /** @var array<string, int|null> $freeSpots null when the event has no limit */
        $freeSpots = [];
        $waitingEvents = [];

        foreach ($confirmable as $registration) {
            $eventId = $registration->eventId();

            if (! array_key_exists($eventId, $freeSpots)) {
                $freeSpots[$eventId] = $this->freeSpots($eventId);
            }

            if ($freeSpots[$eventId] === 0) {
                $skippedFull++;

                continue;
            }

            if ($registration->isOnWaitingList()) {
                $waitingEvents[$eventId] = true;
            }

            $registration->confirm();
            $this->registrationRepository->save($registration);
            $this->announceConfirmation($registration);

            if ($freeSpots[$eventId] !== null) {
                $freeSpots[$eventId]--;
            }
            $confirmed++;
        }

        // Whoever was behind on the waiting list moves up
        foreach (array_keys($waitingEvents) as $eventId) {
            $this->waitingListService->recalculatePositions((string) $eventId);
        }

        return new BulkTransitionResultDTO(changed: $confirmed, skippedInvalid: $skippedInvalid, skippedFull: $skippedFull);
    }

    public function reject(string $registrationId): EventRegistrationResponseDTO
    {
        [$registration, $rejected] = DB::transaction(function () use ($registrationId): array {
            $registration = $this->hold($registrationId);

            // Already rejected: nothing changes and nobody is told again
            if ($registration->state() === RegistrationState::Rejected) {
                return [$registration, false];
            }

            // A cancelled registration cannot be rejected: the domain refuses it
            $registration->reject();
            $this->registrationRepository->save($registration);
            $this->announceRejection($registration);

            return [$registration, true];
        });

        // A rejected confirmed registration frees a spot for the waiting list. Once committed: moving
        // somebody up takes their account, which never goes after the event
        if ($rejected) {
            $this->waitingListService->fillFreeSpots($registration->eventId(), trigger: PromotionTrigger::Rejection);
        }

        return EventRegistrationResponseDTO::fromEntity($registration);
    }

    public function rejectMany(array $registrationIds): BulkTransitionResultDTO
    {
        $eventIds = [];
        $rejected = 0;
        $skipped = 0;

        // All or none: a failure halfway leaves every selected registration as it was
        DB::transaction(function () use ($registrationIds, &$eventIds, &$rejected, &$skipped): void {
            foreach ($this->holdMany($registrationIds) as $registration) {
                // Cancelled and already rejected registrations stay as they are
                if (! $registration->state()->canBeRejected()) {
                    $skipped++;

                    continue;
                }

                $registration->reject();
                $this->registrationRepository->save($registration);
                $this->announceRejection($registration);

                $eventIds[$registration->eventId()] = true;
                $rejected++;
            }
        });

        // Fill only after every selected registration is out, once per event
        foreach (array_keys($eventIds) as $eventId) {
            $this->waitingListService->fillFreeSpots((string) $eventId, trigger: PromotionTrigger::Rejection);
        }

        return new BulkTransitionResultDTO(changed: $rejected, skippedInvalid: $skipped);
    }

    public function moveToWaitingList(string $registrationId): EventRegistrationResponseDTO
    {
        $registration = DB::transaction(function () use ($registrationId): EventRegistration {
            $registration = $this->hold($registrationId);
            $registration->moveToWaitingList($this->registrationRepository->getNextWaitingListPosition($registration->eventId()));
            $this->registrationRepository->save($registration);

            return $registration;
        });

        // The freed spot goes to whoever was already waiting; the moved registration stays on the list
        $this->waitingListService->fillFreeSpots($registration->eventId(), $registration->id()->value);

        return EventRegistrationResponseDTO::fromEntity($registration);
    }

    public function updateConfig(UpdateRegistrationConfigDTO $dto): void
    {
        // Only what the change provides, on top of what is stored (or the defaults of a new
        // config): a form that does not show a field, or hides it, never blanks it
        $config = $this->configRepository->findByEventOrDefault($dto->eventId);

        $setters = [
            'registration_enabled' => fn () => $config->setRegistrationEnabled($dto->registrationEnabled),
            'max_participants' => fn () => $config->setMaxParticipants($dto->maxParticipants),
            'waiting_list_enabled' => fn () => $config->setWaitingListEnabled($dto->waitingListEnabled),
            'max_waiting_list' => fn () => $config->setMaxWaitingList($dto->maxWaitingList),
            'registration_opens_at' => fn () => $config->setRegistrationOpensAt($dto->registrationOpensAt),
            'registration_closes_at' => fn () => $config->setRegistrationClosesAt($dto->registrationClosesAt),
            'cancellation_deadline' => fn () => $config->setCancellationDeadline($dto->cancellationDeadline),
            'requires_confirmation' => fn () => $config->setRequiresConfirmation($dto->requiresConfirmation),
            'requires_payment' => fn () => $config->setRequiresPayment($dto->requiresPayment),
            'members_only' => fn () => $config->setMembersOnly($dto->membersOnly),
            'custom_fields' => fn () => $config->setCustomFields($dto->customFields),
            'confirmation_message' => fn () => $config->setConfirmationMessage($dto->confirmationMessage),
            'notification_email' => fn () => $config->setNotificationEmail($dto->notificationEmail),
        ];

        $information = $config->confirmationMessage();

        foreach ($setters as $field => $set) {
            if ($dto->provides($field)) {
                $set();
            }
        }

        $this->configRepository->save($config);

        if ($config->confirmationMessage() !== $information) {
            $this->logParticipantInformationChange($dto->actorId, $dto->eventId);
        }
    }

    public function updateParticipantInformation(string $eventId, ?string $text, string $actorId): void
    {
        // The entity checks and normalizes the text; only its column is written
        $config = $this->configRepository->findByEventOrDefault($eventId);
        $before = $config->confirmationMessage();
        $config->setConfirmationMessage($text);

        $this->configRepository->updateConfirmationMessage($eventId, $config->confirmationMessage());

        if ($config->confirmationMessage() !== $before) {
            $this->logParticipantInformationChange($actorId, $eventId);
        }
    }

    /**
     * Edited at any time and never reviewed: who changed it and when stays in the log, never the
     * text. Nothing while impersonating: a simulated change is undone with the request.
     */
    private function logParticipantInformationChange(?string $actorId, string $eventId): void
    {
        if (app(ImpersonationContextInterface::class)->isActive()) {
            return;
        }

        Log::info('Event participant information changed', [
            'actor_id' => $actorId,
            'event_id' => $eventId,
        ]);
    }

    public function getUserRegistration(string $eventId, string $userId): ?EventRegistrationResponseDTO
    {
        $this->ensurePublished($eventId);

        $registration = $this->registrationRepository->findByUserAndEvent($userId, $eventId);

        return $registration instanceof EventRegistration
            ? EventRegistrationResponseDTO::fromEntity($registration)
            : null;
    }

    public function find(string $registrationId): ?EventRegistrationResponseDTO
    {
        $registration = $this->registrationRepository->find(
            EventRegistrationId::fromString($registrationId)
        );

        return $registration instanceof EventRegistration
            ? EventRegistrationResponseDTO::fromEntity($registration)
            : null;
    }

    /**
     * Free spots of the event for one more confirmation, or null when it has no limit.
     */
    private function freeSpots(string $eventId): ?int
    {
        $limit = $this->configRepository->findByEventOrDefault($eventId)->participantLimit();

        if ($limit === null) {
            return null;
        }

        return max(0, $limit - $this->registrationRepository->countConfirmedByEvent($eventId));
    }

    /**
     * Sort key of a bulk confirmation: the waiting list first, by position, then pending
     * registrations by the time they registered.
     *
     * @return array{int, int, int|float, string}
     */
    private function confirmationOrder(EventRegistration $registration): array
    {
        return [
            $registration->isOnWaitingList() ? 0 : 1,
            $registration->position() ?? PHP_INT_MAX,
            $registration->createdAt()?->getTimestamp() ?? PHP_INT_MAX,
            $registration->id()->value,
        ];
    }

    /**
     * Tell the person their registration was confirmed by the organisers, once the change is
     * committed.
     */
    private function announceConfirmation(EventRegistration $registration): void
    {
        $event = RegistrationConfirmed::create(
            registrationId: $registration->id()->value,
            eventId: $registration->eventId(),
            userId: $registration->userId(),
        );

        DB::afterCommit(static fn () => Event::dispatch($event));
    }

    /**
     * Tell the person their registration was rejected, once the change is committed: a
     * rolled back rejection never sends the email.
     */
    private function announceRejection(EventRegistration $registration): void
    {
        $event = RegistrationRejected::create(
            registrationId: $registration->id()->value,
            eventId: $registration->eventId(),
            userId: $registration->userId(),
        );

        DB::afterCommit(static fn () => Event::dispatch($event));
    }

    private function determineInitialState(
        EventRegistrationConfig $config,
        int $currentConfirmed,
    ): ?RegistrationState {
        $maxParticipants = $config->participantLimit();

        // No limit (empty or 0) - can be confirmed (or pending if requires confirmation)
        if ($maxParticipants === null) {
            return $config->requiresConfirmation()
                ? RegistrationState::Pending
                : RegistrationState::Pending; // Will be auto-confirmed after creation
        }

        // Has capacity - can be confirmed
        if ($currentConfirmed < $maxParticipants) {
            return $config->requiresConfirmation()
                ? RegistrationState::Pending
                : RegistrationState::Pending;
        }

        // Full - check waiting list
        if ($config->isWaitingListEnabled()) {
            return RegistrationState::WaitingList;
        }

        // Full and no waiting list
        return null;
    }

    /**
     * Members-only events accept association members only; other events accept everyone.
     */
    private function meetsMembersOnlyRequirement(EventRegistrationConfig $config, ?string $userId): bool
    {
        if (! $config->isMembersOnly()) {
            return true;
        }

        return $userId !== null && $this->membershipChecker->isMember($userId);
    }
}
