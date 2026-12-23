<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Application\Services\RegistrationAccountInterface;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\PromotionTrigger;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\Services\Clock;

/**
 * What an account that is deactivated or anonymized leaves behind in the events still to come
 * (event-registrations#163): its registrations are cancelled, and its confirmed spots go to the
 * waiting list. Nothing the person wrote is touched, and nobody is told but whoever gets a spot.
 * Whoever recovers the account signs up again.
 *
 * It may run more than once: an account that is there again is left alone, and a run that failed
 * after the release hands out the spots the next time.
 */
final readonly class GoneAccountRegistrations
{
    public function __construct(
        private RegistrationAccountInterface $accounts,
        private EventRegistrationRepositoryInterface $registrations,
        private WaitingListServiceInterface $waitingList,
        private Clock $clock,
    ) {}

    public function release(string $userId): void
    {
        /** @var array<string, bool> $leftEvents */
        $leftEvents = DB::transaction(function () use ($userId): array {
            // The account first, as an erasure takes it: see RegistrationAccountInterface
            $goneSince = $this->accounts->holdGone($userId);

            return $goneSince instanceof DateTimeImmutable ? $this->cancelUpcoming($userId, $goneSince) : [];
        });

        // Apart from the release: moving somebody up takes that person's account, and holding two
        // accounts at once could block another one that is going too
        foreach ($leftEvents as $eventId => $freedASpot) {
            // As when a person cancels: whoever was only waiting frees no spot, but the people
            // behind move up
            $freedASpot
                ? $this->waitingList->fillFreeSpots($eventId, trigger: PromotionTrigger::AccountGone)
                : $this->waitingList->recalculatePositions($eventId);
        }
    }

    /**
     * @return array<string, bool> the events the account has left since it went, and whether a spot was freed in each
     */
    private function cancelUpcoming(string $userId, DateTimeImmutable $goneSince): array
    {
        $leftEvents = [];

        foreach ($this->registrations->lockUpcomingByUser($userId, $this->clock->now()) as $registration) {
            if ($registration->canBeCancelled()) {
                $leftEvents[$registration->eventId()] = $registration->isActive();
                $registration->cancel();
                $this->registrations->save($registration);
            } elseif ($this->leftSince($registration, $goneSince)) {
                // What it was is not kept, only that whoever waits has a place in the list
                $leftEvents[$registration->eventId()] = $registration->position() === null;
            }
        }

        return $leftEvents;
    }

    /**
     * Cancelled once the account was gone: by an earlier run of this, which may have failed before
     * the spot was given to anybody.
     */
    private function leftSince(EventRegistration $registration, DateTimeImmutable $goneSince): bool
    {
        return $registration->state() === RegistrationState::Cancelled
            && $registration->cancelledAt() instanceof DateTimeImmutable
            && $registration->cancelledAt() >= $goneSince;
    }
}
