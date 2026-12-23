<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Domain\Repositories;

use DateTimeImmutable;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Enums\RegistrationState;
use Modules\EventRegistrations\Domain\ValueObjects\EventRegistrationId;

interface EventRegistrationRepositoryInterface
{
    /**
     * Save a registration (create or update).
     */
    public function save(EventRegistration $registration): void;

    /**
     * Find a registration by ID.
     */
    public function find(EventRegistrationId $id): ?EventRegistration;

    /**
     * Find a registration by ID or throw an exception.
     */
    public function findOrFail(EventRegistrationId $id): EventRegistration;

    /**
     * Find a registration by user and event.
     */
    public function findByUserAndEvent(string $userId, string $eventId): ?EventRegistration;

    /**
     * Delete a registration.
     */
    public function delete(EventRegistrationId $id): void;

    /**
     * Get all registrations for an event.
     *
     * @return array<EventRegistration>
     */
    public function findByEvent(string $eventId): array;

    /**
     * Get registrations for an event with a specific state.
     *
     * @return array<EventRegistration>
     */
    public function findByEventAndState(string $eventId, RegistrationState $state): array;

    /**
     * Get all registrations for a user.
     *
     * @return array<EventRegistration>
     */
    public function findByUser(string $userId): array;

    /**
     * Count confirmed registrations for an event.
     */
    public function countConfirmedByEvent(string $eventId): int;

    /**
     * Count waiting list registrations for an event.
     */
    public function countWaitingListByEvent(string $eventId): int;

    /**
     * Get the next available position in the waiting list.
     */
    public function getNextWaitingListPosition(string $eventId): int;

    /**
     * Get the first registration in the waiting list (lowest position), skipping the given ones.
     *
     * @param  list<string>  $excludeRegistrationIds
     */
    public function findFirstInWaitingList(string $eventId, array $excludeRegistrationIds = []): ?EventRegistration;

    /**
     * Holds the events until the transaction ends, before counting their spots or their waiting list,
     * or giving a place in it: whoever changes any of that at the same time waits, and then counts
     * what this one left. Always in this order: one account at most, the events, the registrations.
     *
     * @param  list<string>  $eventIds
     */
    public function lockEvents(array $eventIds): void;

    /**
     * Read a registration again, holding its row until the transaction ends.
     */
    public function lock(EventRegistrationId $id): ?EventRegistration;

    /**
     * An account's registrations for the events that have not started at that moment, whatever
     * their state, holding their rows until the transaction ends. In id order, as an erasure
     * takes them.
     *
     * @return list<EventRegistration>
     */
    public function lockUpcomingByUser(string $userId, DateTimeImmutable $now): array;

    /**
     * Change the place in the waiting list of a registration that is still on it, and nothing else.
     */
    public function updateWaitingListPosition(EventRegistrationId $id, int $position): void;

    /**
     * The confirmed spot this registration had is free, and nobody has been given it yet.
     */
    public function markSpotToHandOut(EventRegistrationId $id): void;

    /**
     * The registrations of an event whose freed spot is still to be handed out.
     *
     * @return list<string>
     */
    public function spotsToHandOut(string $eventId): array;

    /**
     * @param  list<string>  $registrationIds
     */
    public function markSpotsHandedOut(array $registrationIds): void;

    /**
     * The events still to come where a registration this account cancelled leaves something to do:
     * a spot to hand out, or a gap in the waiting list.
     *
     * @return list<string>
     */
    public function eventsLeftUnsettledBy(string $userId, DateTimeImmutable $now): array;

    /**
     * Get all registrations in the waiting list ordered by position.
     *
     * @return array<EventRegistration>
     */
    public function findWaitingListOrdered(string $eventId): array;
}
