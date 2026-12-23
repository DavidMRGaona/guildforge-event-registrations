<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Application\Services\WaitingListServiceInterface;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;

/**
 * What the staff saves from the registration's edit dialog in the panel. The dialog may have been
 * opened before the account was anonymized, so whether it takes notes is decided again here.
 */
final readonly class RegistrationEditor
{
    public function __construct(
        private EventRegistrationRepositoryInterface $registrations,
        private WaitingListServiceInterface $waitingList,
    ) {}

    /**
     * Notes about an account that no longer names anybody would name them again.
     */
    public function takesNotes(EventRegistrationModel $registration): bool
    {
        return UserModel::query()
            ->withTrashed()
            ->whereKey($registration->user_id)
            ->whereNull('anonymized_at')
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(EventRegistrationModel $registration, array $data): void
    {
        DB::transaction(function () use ($registration, $data): void {
            // The event before the registration, as everywhere: whoever signs up meanwhile counts this
            // one. The spots are not looked at, on purpose: the help guide says so
            $this->registrations->lockEvents([(string) $registration->event_id]);
            // The row lock an erasure takes too: whichever comes second sees what the first one left
            $held = $this->registrations->lock(EventRegistrationId::fromString((string) $registration->getKey()));
            $registration->refresh();

            if (! $this->takesNotes($registration)) {
                unset($data['admin_notes']);
            }

            $registration->fill($data);

            // Any other edit (the notes) leaves the place in the line and the dates as they are
            if (! $held instanceof EventRegistration || ! $registration->isDirty('state')) {
                $registration->save();

                return;
            }

            $wasWaiting = $held->isOnWaitingList();
            $held->setStateByHand($registration->state, $this->registrations->getNextWaitingListPosition($held->eventId()));

            // On the panel's own record, which has to know afterwards that its state changed
            $registration->fill([
                'position' => $held->position(),
                'confirmed_at' => $held->confirmedAt(),
                'cancelled_at' => $held->cancelledAt(),
            ])->save();

            // Whoever was behind on the waiting list moves up
            if ($wasWaiting) {
                $this->waitingList->recalculatePositions($held->eventId());
            }
        });
    }
}
