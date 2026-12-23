<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\EventRegistrations\Application\DTOs\EventRegistrationResponseDTO;
use Modules\EventRegistrations\Application\Services\RegistrationAccountInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Domain\Enums\ConfirmationSource;
use Modules\EventRegistrations\Domain\Enums\PromotionTrigger;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Events\RegistrationConfirmed;
use Modules\EventRegistrations\Domain\Events\UserRegisteredToEvent;
use Modules\EventRegistrations\Domain\Events\WaitingListPromoted;
use Modules\EventRegistrations\Domain\Exceptions\AccountUnavailableException;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationConfigRepositoryInterface;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\Services\Clock;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Infrastructure\Analytics\RegistrationUsage;

final readonly class WaitingListService implements WaitingListServiceInterface
{
    public function __construct(
        private EventRegistrationRepositoryInterface $registrationRepository,
        private EventRegistrationConfigRepositoryInterface $configRepository,
        private Clock $clock,
        private RegistrationUsage $usage,
        private RegistrationAccountInterface $accounts,
    ) {}

    /**
     * @param  array<string, mixed>  $formData
     */
    public function addToWaitingList(
        string $eventId,
        string $userId,
        array $formData = [],
        ?EventRegistration $existingRegistration = null,
        ?EventRegistrationConfig $config = null,
        ?string $notes = null,
    ): EventRegistrationResponseDTO {
        return DB::transaction(function () use ($eventId, $userId, $formData, $existingRegistration, $config, $notes): EventRegistrationResponseDTO {
            // The account first, as an erasure takes it: see RegistrationAccountInterface
            $this->accounts->hold($userId);
            $this->registrationRepository->lockEvents([$eventId]);

            $position = $this->registrationRepository->getNextWaitingListPosition($eventId);

            // Reactivate existing cancelled/rejected registration or create new one
            if ($existingRegistration instanceof EventRegistration && $existingRegistration->state()->isFinal()) {
                $registration = $existingRegistration;
                $registration->reactivate(RegistrationState::WaitingList, $formData, $notes, $config?->askedQuestions() ?? []);
                $registration->updatePosition($position);
            } else {
                $registration = new EventRegistration(
                    id: EventRegistrationId::generate(),
                    eventId: $eventId,
                    userId: $userId,
                    state: RegistrationState::WaitingList,
                    position: $position,
                    formData: $formData,
                    notes: $notes,
                    formQuestions: $config?->askedQuestions() ?? [],
                );
            }

            $this->registrationRepository->save($registration);

            $registered = UserRegisteredToEvent::create(
                registrationId: $registration->id()->value,
                eventId: $registration->eventId(),
                userId: $registration->userId(),
                state: $registration->state(),
                position: $position,
            );
            // Announced once committed: a queued listener must find the registration
            DB::afterCommit(static fn () => Event::dispatch($registered));

            // Only the web gets here: the staff moves people with moveToWaitingList()
            $this->usage->waitlisted($config);

            return EventRegistrationResponseDTO::fromEntity($registration);
        });
    }

    public function promoteNext(
        string $eventId,
        ?string $excludeRegistrationId = null,
        PromotionTrigger $trigger = PromotionTrigger::StaffChange,
    ): ?EventRegistrationResponseDTO {
        $config = $this->configRepository->findByEventOrDefault($eventId);

        // Nobody is promoted once the event has started, whoever freed the spot
        if ($config->hasEventStarted($this->clock->now())) {
            return null;
        }

        $passedOver = $excludeRegistrationId === null ? [] : [$excludeRegistrationId];

        while (($candidate = $this->registrationRepository->findFirstInWaitingList($eventId, $passedOver)) instanceof EventRegistration) {
            $promoted = $this->promote($candidate, $trigger, $config, null);

            if ($promoted instanceof EventRegistrationResponseDTO) {
                return $promoted;
            }

            $passedOver[] = $candidate->id()->value;
        }

        return null;
    }

    public function fillFreeSpots(
        string $eventId,
        ?string $excludeRegistrationId = null,
        PromotionTrigger $trigger = PromotionTrigger::StaffChange,
    ): int {
        // The spots left by accounts that are gone are dealt with here, whoever asked and whether
        // somebody took them or not: one still marked would later give away a spot the staff keeps free
        $freedByGoneAccounts = $this->registrationRepository->spotsToHandOut($eventId);

        $promoted = $this->promoteWhileThereAreFreeSpots($eventId, $excludeRegistrationId, $trigger);

        // Someone may have left the list with no promotion (rejected, deleted, moved): close the gap
        $this->recalculatePositions($eventId);
        $this->registrationRepository->markSpotsHandedOut($freedByGoneAccounts);

        return $promoted;
    }

    private function promoteWhileThereAreFreeSpots(string $eventId, ?string $excludeRegistrationId, PromotionTrigger $trigger): int
    {
        $config = $this->configRepository->findByEventOrDefault($eventId);

        // No waiting list, or the event has started: nobody is promoted
        if (! $config->isWaitingListEnabled() || $config->hasEventStarted($this->clock->now())) {
            return 0;
        }

        $maxParticipants = $config->participantLimit();
        // Nobody is looked at twice, whether they get a spot or are passed over: it always ends
        $seen = $excludeRegistrationId === null ? [] : [$excludeRegistrationId];
        $promoted = 0;

        // promote() counts the spots again once it holds the event: this is only to know when to stop
        while (
            ($candidate = $this->registrationRepository->findFirstInWaitingList($eventId, $seen)) instanceof EventRegistration
            && ($maxParticipants === null || $this->registrationRepository->countConfirmedByEvent($eventId) < $maxParticipants)
        ) {
            $seen[] = $candidate->id()->value;

            if ($this->promote($candidate, $trigger, $config, $maxParticipants) instanceof EventRegistrationResponseDTO) {
                $promoted++;
            }
        }

        return $promoted;
    }

    /**
     * Gives the spot to one person of the waiting list. Null when they cannot have it, for the
     * next one to be tried: their account is gone, they are no longer waiting, or somebody took the
     * last spot meanwhile. No limit, no count.
     */
    private function promote(
        EventRegistration $candidate,
        PromotionTrigger $trigger,
        EventRegistrationConfig $config,
        ?int $limit,
    ): ?EventRegistrationResponseDTO {
        $registration = DB::transaction(function () use ($candidate, $limit): ?EventRegistration {
            // The account first, as an erasure takes it: see RegistrationAccountInterface
            try {
                $this->accounts->hold($candidate->userId());
            } catch (AccountUnavailableException) {
                return null;
            }

            $this->registrationRepository->lockEvents([$candidate->eventId()]);

            if ($limit !== null && $this->registrationRepository->countConfirmedByEvent($candidate->eventId()) >= $limit) {
                return null;
            }

            $registration = $this->registrationRepository->lock($candidate->id());

            if (! $registration instanceof EventRegistration || ! $registration->canBePromoted()) {
                return null;
            }

            $registration->promoteFromWaitingList();
            $this->registrationRepository->save($registration);
            $this->recalculatePositions($registration->eventId());

            return $registration;
        });

        if (! $registration instanceof EventRegistration) {
            return null;
        }

        // Dispatch events
        Event::dispatch(WaitingListPromoted::create(
            registrationId: $registration->id()->value,
            eventId: $registration->eventId(),
            userId: $registration->userId(),
            previousPosition: $candidate->position() ?? 1,
        ));

        Event::dispatch(RegistrationConfirmed::create(
            registrationId: $registration->id()->value,
            eventId: $registration->eventId(),
            userId: $registration->userId(),
            source: ConfirmationSource::WaitingListPromotion,
        ));

        // One counts the promotion, the other the confirmation: both are meant
        $this->usage->promoted($trigger);
        $this->usage->confirmed($config, ConfirmationSource::WaitingListPromotion);

        return EventRegistrationResponseDTO::fromEntity($registration);
    }

    public function getPosition(string $eventId, string $userId): ?int
    {
        $registration = $this->registrationRepository->findByUserAndEvent($userId, $eventId);

        if (! $registration instanceof EventRegistration || $registration->state() !== RegistrationState::WaitingList) {
            return null;
        }

        return $registration->position();
    }

    /**
     * @return array<EventRegistrationResponseDTO>
     */
    public function getWaitingList(string $eventId): array
    {
        $registrations = $this->registrationRepository->findWaitingListOrdered($eventId);

        return array_map(
            EventRegistrationResponseDTO::fromEntity(...),
            $registrations
        );
    }

    public function recalculatePositions(string $eventId): void
    {
        DB::transaction(function () use ($eventId): void {
            $this->registrationRepository->lockEvents([$eventId]);

            foreach ($this->registrationRepository->findWaitingListOrdered($eventId) as $index => $registration) {
                if ($registration->position() !== $index + 1) {
                    // Only the place: an account that goes cancels its own without holding the event
                    $this->registrationRepository->updateWaitingListPosition($registration->id(), $index + 1);
                }
            }
        });
    }
}
