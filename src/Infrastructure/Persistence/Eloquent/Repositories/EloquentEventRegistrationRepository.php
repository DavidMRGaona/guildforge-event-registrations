<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Repositories;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationNotFoundException;
use Modules\EventRegistrations\Domain\Repositories\EventRegistrationRepositoryInterface;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;
use Modules\EventRegistrations\Infrastructure\Persistence\Eloquent\Models\EventRegistrationModel;

final readonly class EloquentEventRegistrationRepository implements EventRegistrationRepositoryInterface
{
    public function __construct(private TimezoneServiceInterface $timezone) {}

    public function save(EventRegistration $registration): void
    {
        $model = EventRegistrationModel::query()->find($registration->id()->value)
            ?? new EventRegistrationModel(['id' => $registration->id()->value]);

        $model->fill([
            'event_id' => $registration->eventId(),
            'user_id' => $registration->userId(),
            'state' => $registration->state()->value,
            'position' => $registration->position(),
            'confirmed_at' => $registration->confirmedAt(),
            'cancelled_at' => $registration->cancelledAt(),
        ]);

        // What people wrote goes into an existing row only when this operation wrote it: the
        // entity may have been read before an erasure
        if (! $model->exists || $registration->hasNewAnswers()) {
            $model->fill(['form_data' => $registration->formData(), 'form_questions' => $registration->formQuestions()]);
        }

        if (! $model->exists || $registration->hasNewNotes()) {
            $model->fill(['notes' => $registration->notes()]);
        }

        if (! $model->exists || $registration->hasNewAdminNotes()) {
            $model->fill(['admin_notes' => $registration->adminNotes()]);
        }

        $model->save();
    }

    public function find(EventRegistrationId $id): ?EventRegistration
    {
        $model = EventRegistrationModel::query()->find($id->value);

        return $model !== null ? $this->toEntity($model) : null;
    }

    public function findOrFail(EventRegistrationId $id): EventRegistration
    {
        $registration = $this->find($id);

        if (! $registration instanceof EventRegistration) {
            throw RegistrationNotFoundException::withId($id->value);
        }

        return $registration;
    }

    public function findByUserAndEvent(string $userId, string $eventId): ?EventRegistration
    {
        $model = EventRegistrationModel::query()
            ->where('user_id', $userId)
            ->where('event_id', $eventId)
            ->first();

        return $model !== null ? $this->toEntity($model) : null;
    }

    public function delete(EventRegistrationId $id): void
    {
        // Through the model, so its deletion is announced (the activity contract reads it)
        EventRegistrationModel::query()->find($id->value)?->delete();
    }

    /**
     * @return array<EventRegistration>
     */
    public function findByEvent(string $eventId): array
    {
        return EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->orderBy('created_at')
            ->get()
            ->map(fn (EventRegistrationModel $model) => $this->toEntity($model))
            ->all();
    }

    /**
     * @return array<EventRegistration>
     */
    public function findByEventAndState(string $eventId, RegistrationState $state): array
    {
        return EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->where('state', $state->value)
            ->orderBy('created_at')
            ->get()
            ->map(fn (EventRegistrationModel $model) => $this->toEntity($model))
            ->all();
    }

    /**
     * @return array<EventRegistration>
     */
    public function findByUser(string $userId): array
    {
        return EventRegistrationModel::query()
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (EventRegistrationModel $model) => $this->toEntity($model))
            ->all();
    }

    public function countConfirmedByEvent(string $eventId): int
    {
        return EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->where('state', RegistrationState::Confirmed->value)
            ->count();
    }

    public function countWaitingListByEvent(string $eventId): int
    {
        return EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->where('state', RegistrationState::WaitingList->value)
            ->count();
    }

    public function getNextWaitingListPosition(string $eventId): int
    {
        $maxPosition = EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->where('state', RegistrationState::WaitingList->value)
            ->max('position');

        return ($maxPosition ?? 0) + 1;
    }

    /**
     * @param  list<string>  $excludeRegistrationIds
     */
    public function findFirstInWaitingList(string $eventId, array $excludeRegistrationIds = []): ?EventRegistration
    {
        $model = EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->where('state', RegistrationState::WaitingList->value)
            ->whereKeyNot($excludeRegistrationIds)
            ->orderBy('position')
            // Two could share a place before event-registrations#174: whoever signed up first goes first
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();

        return $model !== null ? $this->toEntity($model) : null;
    }

    /**
     * @param  list<string>  $eventIds
     */
    public function lockEvents(array $eventIds): void
    {
        // The table itself: the model hides the events of a proposal taken back. `FOR NO KEY
        // UPDATE`, so a row that names the event can still be inserted. SQLite has no row locks
        DB::table('events')->whereIn('id', $eventIds)->orderBy('id')->lock('for no key update')->pluck('id');
    }

    public function lock(EventRegistrationId $id): ?EventRegistration
    {
        $model = EventRegistrationModel::query()->lockForUpdate()->find($id->value);

        return $model !== null ? $this->toEntity($model) : null;
    }

    /**
     * @return list<EventRegistration>
     */
    public function lockUpcomingByUser(string $userId, DateTimeImmutable $now): array
    {
        return array_values($this->upcomingByUser($userId, $now)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->map(fn (EventRegistrationModel $model) => $this->toEntity($model))
            ->all());
    }

    public function updateWaitingListPosition(EventRegistrationId $id, int $position): void
    {
        EventRegistrationModel::query()
            ->whereKey($id->value)
            ->where('state', RegistrationState::WaitingList->value)
            ->update(['position' => $position]);
    }

    public function markSpotToHandOut(EventRegistrationId $id): void
    {
        EventRegistrationModel::query()->whereKey($id->value)->update(['spot_to_hand_out' => true]);
    }

    /**
     * @return list<string>
     */
    public function spotsToHandOut(string $eventId): array
    {
        return array_values(EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->where('spot_to_hand_out', true)
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all());
    }

    /**
     * @param  list<string>  $registrationIds
     */
    public function markSpotsHandedOut(array $registrationIds): void
    {
        EventRegistrationModel::query()->whereKey($registrationIds)->update(['spot_to_hand_out' => false]);
    }

    /**
     * @return list<string>
     */
    public function eventsLeftUnsettledBy(string $userId, DateTimeImmutable $now): array
    {
        return array_values($this->upcomingByUser($userId, $now)
            ->where(fn (Builder $query) => $query
                ->where('spot_to_hand_out', true)
                // It keeps the place it had in the waiting list
                ->orWhere(fn (Builder $query) => $query
                    ->where('state', RegistrationState::Cancelled->value)
                    ->whereNotNull('position')))
            ->orderBy('event_id')
            ->pluck('event_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all());
    }

    /**
     * @return Builder<EventRegistrationModel>
     */
    private function upcomingByUser(string $userId, DateTimeImmutable $now): Builder
    {
        return EventRegistrationModel::query()
            ->where('user_id', $userId)
            // The table itself: the model hides the events of a proposal taken back
            ->whereIn('event_id', DB::table('events')->select('id')->where('start_date', '>', $this->timezone->toStorage($now)));
    }

    /**
     * @return array<EventRegistration>
     */
    public function findWaitingListOrdered(string $eventId): array
    {
        return EventRegistrationModel::query()
            ->where('event_id', $eventId)
            ->where('state', RegistrationState::WaitingList->value)
            ->orderBy('position')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (EventRegistrationModel $model) => $this->toEntity($model))
            ->all();
    }

    private function toEntity(EventRegistrationModel $model): EventRegistration
    {
        return new EventRegistration(
            id: EventRegistrationId::fromString((string) $model->id),
            eventId: (string) $model->event_id,
            userId: (string) $model->user_id,
            state: $model->state,
            position: $model->position,
            formData: $model->form_data ?? [],
            notes: $model->notes,
            adminNotes: $model->admin_notes,
            confirmedAt: $model->confirmed_at !== null
                ? DateTimeImmutable::createFromMutable($model->confirmed_at->toDateTime())
                : null,
            cancelledAt: $model->cancelled_at !== null
                ? DateTimeImmutable::createFromMutable($model->cancelled_at->toDateTime())
                : null,
            createdAt: $model->created_at !== null
                ? DateTimeImmutable::createFromMutable($model->created_at->toDateTime())
                : null,
            updatedAt: $model->updated_at !== null
                ? DateTimeImmutable::createFromMutable($model->updated_at->toDateTime())
                : null,
            formQuestions: $model->form_questions ?? [],
        );
    }
}
