<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Application\Services;

use Modules\EventRegistrations\Application\DTOs\EventRegistrationResponseDTO;
use Modules\EventRegistrations\Domain\Entities\EventRegistration;
use Modules\EventRegistrations\Domain\Entities\EventRegistrationConfig;
use Modules\EventRegistrations\Domain\Enums\PromotionTrigger;

interface WaitingListServiceInterface
{
    /**
     * Add a user to the waiting list.
     *
     * @param  array<string, mixed>  $formData
     * @param  EventRegistration|null  $existingRegistration  Optional existing cancelled registration to reactivate
     * @param  EventRegistrationConfig|null  $config  The event's config when the caller already holds it (the questions asked and usage analytics)
     * @param  string|null  $notes  What the person wrote for the organisers
     */
    public function addToWaitingList(
        string $eventId,
        string $userId,
        array $formData = [],
        ?EventRegistration $existingRegistration = null,
        ?EventRegistrationConfig $config = null,
        ?string $notes = null,
    ): EventRegistrationResponseDTO;

    /**
     * Promote the next user from waiting list to confirmed, skipping $excludeRegistrationId.
     * Promotes one person with no capacity check: callers that react to a freed spot
     * use fillFreeSpots(), the capacity-aware entry point, which checks the free spots first.
     * An account that was deactivated or anonymized is passed over, for the next person.
     * Promotes nobody (returns null) once the event has started. $trigger says what freed the spot,
     * for the usage analytics only.
     */
    public function promoteNext(
        string $eventId,
        ?string $excludeRegistrationId = null,
        PromotionTrigger $trigger = PromotionTrigger::StaffChange,
    ): ?EventRegistrationResponseDTO;

    /**
     * Promote from the waiting list until the free confirmed spots are filled, before the event
     * starts only, passing over the accounts that are gone. Called whenever a confirmed spot may have been freed, by a user or by the staff.
     * $trigger says what freed the spot, for the usage analytics only.
     * $excludeRegistrationId is never promoted (a registration the staff has just moved there).
     * It always renumbers the waiting list afterwards, even when nobody was promoted, and takes the
     * spots that accounts now gone had left to hand out as dealt with.
     *
     * @return int How many registrations were promoted
     */
    public function fillFreeSpots(
        string $eventId,
        ?string $excludeRegistrationId = null,
        PromotionTrigger $trigger = PromotionTrigger::StaffChange,
    ): int;

    /**
     * Get a user's position in the waiting list.
     */
    public function getPosition(string $eventId, string $userId): ?int;

    /**
     * Get all users in the waiting list ordered by position.
     *
     * @return array<EventRegistrationResponseDTO>
     */
    public function getWaitingList(string $eventId): array;

    /**
     * Recalculate positions in the waiting list.
     * Used after a user is promoted or removed.
     */
    public function recalculatePositions(string $eventId): void;
}
