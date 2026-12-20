<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Application\Services;

use Modules\EventRegistrations\Application\DTOs\BulkTransitionResultDTO;
use Modules\EventRegistrations\Application\DTOs\EventRegistrationResponseDTO;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\DTOs\UpdateRegistrationConfigDTO;
use Modules\EventRegistrations\Domain\Exceptions\AlreadyRegisteredException;
use Modules\EventRegistrations\Domain\Exceptions\CannotCancelRegistrationException;
use Modules\EventRegistrations\Domain\Exceptions\EventFullException;
use Modules\EventRegistrations\Domain\Exceptions\InvalidRegistrationTransitionException;
use Modules\EventRegistrations\Domain\Exceptions\MembersOnlyException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationClosedException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationNotFoundException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationRejectedException;

interface EventRegistrationServiceInterface
{
    /**
     * Register a user to an event.
     *
     * @throws RegistrationClosedException
     * @throws EventFullException
     * @throws AlreadyRegisteredException
     * @throws RegistrationRejectedException a rejected registration cannot be requested again
     * @throws MembersOnlyException
     */
    public function register(RegisterToEventDTO $dto): EventRegistrationResponseDTO;

    /**
     * Whether the user meets the members-only requirement of the event: always true when the
     * event is open to everyone; for a members-only event, only association members do
     * (a guest, null, never does). The same check register() enforces.
     */
    public function meetsMembersOnly(string $eventId, ?string $userId): bool;

    /**
     * Cancel a user's registration.
     *
     * @throws RegistrationNotFoundException
     * @throws CannotCancelRegistrationException
     */
    public function cancel(string $eventId, string $userId): void;

    /**
     * Confirm a pending or waiting registration (admin action) while a spot is free; one from
     * the waiting list moves the people behind it up.
     *
     * @throws RegistrationNotFoundException
     * @throws InvalidRegistrationTransitionException when its state cannot be confirmed
     * @throws EventFullException when the event has no free spot
     */
    public function confirm(string $registrationId): EventRegistrationResponseDTO;

    /**
     * Confirm several registrations up to the free spots: the waiting list first, by position,
     * then pending ones, oldest first. Those whose state cannot be confirmed, and those left
     * without a spot, are skipped and keep their state.
     *
     * @param  array<string>  $registrationIds
     */
    public function confirmMany(array $registrationIds): BulkTransitionResultDTO;

    /**
     * Reject a registration (admin action). An already rejected one is left as it is.
     *
     * @throws RegistrationNotFoundException
     * @throws InvalidRegistrationTransitionException when it is cancelled
     */
    public function reject(string $registrationId): EventRegistrationResponseDTO;

    /**
     * Reject several registrations, then fill the freed spots once, so a waiting person who is
     * also being rejected is never promoted in between. Cancelled and already rejected
     * registrations are skipped.
     *
     * @param  array<string>  $registrationIds
     */
    public function rejectMany(array $registrationIds): BulkTransitionResultDTO;

    /**
     * Move a registration to the waiting list (admin action).
     *
     * @throws RegistrationNotFoundException
     * @throws InvalidRegistrationTransitionException when it is neither pending nor confirmed
     */
    public function moveToWaitingList(string $registrationId): EventRegistrationResponseDTO;

    /**
     * Update registration config for an event: only the fields the DTO provides change, the
     * rest keep what is stored.
     */
    public function updateConfig(UpdateRegistrationConfigDTO $dto): void;

    /**
     * Change only the event's «Información para los inscritos», at any time and without review,
     * logging who changed it (never the text). Whoever calls it has checked they may.
     *
     * @throws \InvalidArgumentException when the text is over the common length
     */
    public function updateParticipantInformation(string $eventId, ?string $text, string $actorId): void;

    /**
     * Get a user's registration for an event.
     */
    public function getUserRegistration(string $eventId, string $userId): ?EventRegistrationResponseDTO;

    /**
     * Get a registration by ID.
     */
    public function find(string $registrationId): ?EventRegistrationResponseDTO;
}
