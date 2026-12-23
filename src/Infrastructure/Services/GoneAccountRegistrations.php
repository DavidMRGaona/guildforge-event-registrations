<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Application\Services\RegistrationAccountInterface;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\Services\Clock;
use Modules\EventRegistrations\Jobs\HandOutFreedSpots;

/**
 * What an account that is deactivated or anonymized leaves behind in the events still to come
 * (event-registrations#163): its registrations are cancelled, and its confirmed spots go to the
 * waiting list. Nothing the person wrote is touched, and nobody is told but whoever gets a spot.
 * Whoever recovers the account signs up again.
 *
 * It may run more than once: an account that is there again loses nothing, and whatever an earlier
 * run left to hand out is asked for again.
 */
final readonly class GoneAccountRegistrations
{
    public function __construct(
        private RegistrationAccountInterface $accounts,
        private EventRegistrationRepositoryInterface $registrations,
        private Clock $clock,
    ) {}

    public function release(string $userId): void
    {
        DB::transaction(function () use ($userId): void {
            // The account first, as an erasure takes it: see RegistrationAccountInterface
            if ($this->accounts->holdGone($userId)) {
                $this->cancelUpcoming($userId);
            }
        });

        // Apart from the release: moving somebody up takes that person's account, and holding two
        // accounts at once could block another one that is going too
        foreach ($this->registrations->eventsLeftUnsettledBy($userId, $this->clock->now()) as $eventId) {
            HandOutFreedSpots::dispatch($eventId);
        }
    }

    private function cancelUpcoming(string $userId): void
    {
        foreach ($this->registrations->lockUpcomingByUser($userId, $this->clock->now()) as $registration) {
            if (! $registration->canBeCancelled()) {
                continue;
            }

            // Asked before cancelling: nothing else on the row tells it afterwards
            $hadASpot = $registration->isActive();
            $registration->cancel();
            $this->registrations->save($registration);

            if ($hadASpot) {
                $this->registrations->markSpotToHandOut($registration->id());
            }
        }
    }
}
