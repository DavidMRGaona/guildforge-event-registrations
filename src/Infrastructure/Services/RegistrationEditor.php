<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;

/**
 * What the staff saves from the registration's edit dialog in the panel. The dialog may have been
 * opened before the account was anonymized, so whether it takes notes is decided again here.
 */
final readonly class RegistrationEditor
{
    public function __construct(private EventRegistrationRepositoryInterface $registrations) {}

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
            EventRegistrationModel::query()->whereKey($registration->getKey())->lockForUpdate()->value('id');
            $registration->refresh();

            if (! $this->takesNotes($registration)) {
                unset($data['admin_notes']);
            }

            $registration->fill($data);

            // Whoever goes into the waiting list goes to the end of the line; any other edit of
            // somebody already waiting (their notes) leaves them in their place
            if ($registration->isDirty('state') && $registration->state === RegistrationState::WaitingList) {
                $registration->position = $this->registrations->getNextWaitingListPosition((string) $registration->event_id);
            }

            $registration->save();
        });
    }
}
